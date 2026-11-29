import { useState } from 'react'

import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import AiProcessView from '@/components/simedia/create/AiProcessView'
import type { ArticleScopeFilter } from '@/components/simedia/create/CreatePickDialog'
import CreateSetupDialog, { type SetupResult, type SetupStep } from '@/components/simedia/create/CreateSetupDialog'
import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import type { CreateMode } from '@/components/simedia/create/CreateModeDialog'
import type { ReferenceKind } from '@/types/wizard'
import {
  DEFAULT_FRAMING,
  buildSavePayload,
  carouselSlideCount,
  draftSeedForReference,
  flowSetupCount,
  flowSteps,
  formatForMediaCount,
  renderFingerprint,
  slidesFor
} from '@/lib/wizard'
import { renderSlides, uploadMedia, uploadVideoCovers, uploadVideoOverlays } from '@/lib/draft-export'
import { apiHeaders } from '@/lib/http'
import { useAiGeneration } from '@/lib/use-ai-generation'
import { TEMPLATES } from '@/configs/templates'

const allTemplates = (custom: NarviaTemplate[]): NarviaTemplate[] => {
  const byId = new Map(custom.map((template) => [template.id, template]))

  for (const template of TEMPLATES) {
    if (!byId.has(template.id)) {
      byId.set(template.id, template)
    }
  }

  return [...byId.values()]
}
import type { InstagramAccount, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'
import type { ScrapedReference, WizardDraft, WizardMedia, WizardReference, WizardStep } from '@/types/wizard'

export type CreateFlowProps = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
  customTemplates?: NarviaTemplate[]
  initialDraftId: number | null
  initialReference?: ScrapedReference | null
  onClose: () => void
  onRefresh: () => void
  onSaved: (contentId: number) => void
}

type Stage = 'setup' | 'ai-process' | 'wizard'

/** The drawn slides as wizard media, in their original positions, skipping any the provider failed. */
const mediaFromGenerated = (urls: (string | null)[]): WizardMedia[] =>
  urls.flatMap((url, index) =>
    url === null
      ? []
      : [
          {
            id: `ai-${index}-${Date.now()}`,
            name: `generated-${index + 1}`,
            size: 0,
            mime: 'image/jpeg',
            url,
            source: 'ai' as const,
            framing: DEFAULT_FRAMING
          }
        ]
  )

/**
 * One JSON call, tagged so Laravel's CSRF middleware accepts it.
 *
 * These endpoints answer JSON, never a page. Going through Inertia's router left a raw JSON body on
 * screen whenever a call failed, because the router expects a page back.
 */
const apiRequest = async <T,>(method: string, url: string, body: unknown): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(),
    body: JSON.stringify(body)
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as {
      message?: string
      errors?: Record<string, string[]>
    } | null

    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `The draft could not be saved (HTTP ${response.status}).`
    )
  }

  return (await response.json()) as T
}

/**
 * Overlay the model's slide copy onto the seeded slides.
 *
 * The seed already has the right number of slides and their media; only the words change, and the
 * closing slide keeps its call to action when the model left it blank.
 */
const slidesFromSeed = (
  seed: Partial<WizardDraft>,
  headlines: string[],
  bodies: string[] | null | undefined
): WizardDraft['slides'] =>
  (seed.slides ?? []).map((slide, index) => ({
    ...slide,
    headline: headlines[index]?.trim() === '' ? slide.headline : (headlines[index] ?? slide.headline),
    body: bodies?.[index] ?? slide.body
  }))

/**
 * Create page.
 *
 * The account comes first, then the mode: the operator names where the post goes before deciding
 * how it is made. A generated draft asks for a source and a slide count, runs the generation, then
 * opens the wizard on Media. A manual draft goes straight to the wizard.
 */
export const CreateFlow = ({
  accounts,
  news,
  instagramPosts,
  customTemplates = [],
  initialDraftId,
  initialReference = null,
  onClose,
  onRefresh,
  onSaved
}: CreateFlowProps) => {
  const { t } = useLocale()
  // Editing an existing draft: the opening page stashed it under this id. Read once, so a later
  // state change does not re-seed the flow.
  const editId = initialDraftId === null ? null : String(initialDraftId)
  const [initialDraft] = useState<Partial<WizardDraft> | null>(() => {
    if (!editId) {
      return null
    }

    try {
      const raw = sessionStorage.getItem(`simedia:edit-draft:${editId}`)

      return raw ? (JSON.parse(raw) as Partial<WizardDraft>) : null
    } catch {
      return null
    }
  })

  const [initialStep] = useState<WizardStep | null>(() => {
    if (!editId) {
      return null
    }

    const key = `simedia:open-at:${editId}`
    const value = sessionStorage.getItem(key)

    sessionStorage.removeItem(key)

    return value === 'media' ? 0 : null
  })
  const [stage, setStage] = useState<Stage>(initialDraft ? 'wizard' : 'setup')
  const [account, setAccount] = useState<InstagramAccount | null>(() => {
    if (!initialDraft) {
      return null
    }

    return accounts.find((entry) => entry.handle === initialDraft.accountName) ?? accounts[0] ?? null
  })
  const [mode, setMode] = useState<CreateMode | null>(initialReference ? 'ai' : null)
  /** Which setup question the wizard's Prev returns to. */
  const [setupResume, setSetupResume] = useState<SetupStep>('account')
  // Null until the operator picks one: the source step must open with nothing selected, or Next
  // would carry a reply they never gave.
  const [kind, setKind] = useState<ReferenceKind | null>(initialReference ? 'url' : null)
  const [reference, setReference] = useState<WizardReference>(
    initialReference ? { kind: 'url', id: initialReference.id, scraped: initialReference } : null
  )
  const [slideCount, setSlideCount] = useState(1)
  // Null means "the operator has not chosen here": an edited draft keeps the style it was saved
  // with, and a new draft falls back to the default.
  const [imageStyle, setImageStyle] = useState<string | null>(null)
  const [scope, setScope] = useState<ArticleScopeFilter>('all')
  const [generated, setGenerated] = useState<Partial<WizardDraft> | null>(initialDraft)
  // The row being edited. Seeded from `?draft=`, or every save fell through to POST and left a
  // second identical draft behind — the pile on the Content page.
  const [draftContentId, setDraftContentId] = useState<number | null>(() => {
    const id = Number(editId)

    return Number.isInteger(id) && id > 0 ? id : null
  })

  const leave = () => {
    onClose()
  }

  const isAiMode = mode === 'ai' || mode === 'google_image'

  /** The wizard's Media step is the setup's next question, not a restart at Account. */
  const resumeSetup = () => {
    setSetupResume(mode === 'manual' || initialReference !== null ? 'how' : isAiMode ? 'reference' : 'account')
    setStage('setup')
  }

  const sourceTitle =
    (reference?.kind === 'url'
      ? reference.scraped.title
      : reference?.kind === 'news'
        ? news.find((item) => String(item.id) === reference.id)?.title
        : instagramPosts.find((post) => String(post.id) === reference?.id)?.headline) ?? ''

  // The generated draft comes from the server: the dialog polls a real request, and the seed below
  // fills the wizard from what the model actually wrote and the image batch drew.
  const generation = useAiGeneration({
    accountId: account === null ? null : Number(account.id),
    templateId: account?.template_id ?? null,
    news,
    posts: instagramPosts,
    reference,
    slideCount,
    onContentCreated: setDraftContentId,
    onGenerated: (draft) => {
      const seed = draftSeedForReference(reference, news, instagramPosts)
      const ai = draft as {
        versionId?: number
        headline?: string
        opening?: string
        caption?: string
        hashtags?: string
        slideHeadlines?: string[] | null
        slideBodies?: string[] | null
        category?: string | null
        mediaUrls?: (string | null)[]
      }

      // Drawn slides win; a provider outage leaves the reference's own picture in place, so the
      // wizard still opens with something to look at.
      const isReel = seed.format === 'Reels' && (ai.mediaUrls?.length ?? 0) <= 1
      const seedVideo = seed.media?.[0]?.kind === 'video' ? seed.media[0] : null
      const drawn = seedVideo
        ? mediaFromGenerated((ai.mediaUrls ?? []).slice(1))
        : mediaFromGenerated(ai.mediaUrls ?? [])
      const media = isReel ? (seed.media ?? []) : seedVideo ? [seedVideo, ...drawn] : drawn.length > 0 ? drawn : (seed.media ?? [])
      const format = isReel ? 'Reels' : formatForMediaCount(media.length)
      const slides = slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))

      setGenerated({
        ...seed,
        accountName: account?.handle ?? seed.accountName ?? '',
        // The seed row already carries the account's template; the wizard must agree with it, or
        // the preview draws one design while the saved target holds another.
        templateId: account?.template_id ?? null,
        media,
        format,
        aspect: isReel ? '9/16' : '4/5',
        slideCount: Math.max(1, media.length),
        slides: slidesFromSeed({ slides }, ai.slideHeadlines ?? [], ai.slideBodies),
        headline: ai.headline ?? seed.headline,
        opening: ai.opening ?? seed.opening,
        caption: ai.caption ?? seed.caption,
        // The pipeline already joined the server's array into one space-separated string; joining
        // again here threw `join is not a function` and killed the whole generation callback.
        hashtags: ai.hashtags ?? seed.hashtags,
        category: ai.category ?? seed.category,
        selectedVersionId: ai.versionId !== undefined ? String(ai.versionId) : null
      })
    }
  })

  const wizardSeed = generated ?? draftSeedForReference(reference, news, instagramPosts)
  // A style picked in the setup wins; an edited draft keeps the style it was saved with.
  const wizardStyle = imageStyle ?? wizardSeed.imageStyle ?? 'photo'
  const wizardDraft = account
    ? { ...wizardSeed, accountName: account.handle, imageStyle: wizardStyle }
    : { ...wizardSeed, imageStyle: wizardStyle }

  return (
    <>
        {stage === 'setup' && (
          <CreateSetupDialog
            accounts={accounts}
            news={news}
            posts={instagramPosts}
            account={account}
            mode={mode}
            reference={reference}
            kind={kind}
            scope={scope}
            slideCount={slideCount}
            imageStyle={imageStyle ?? 'photo'}
            hasPresetReference={initialReference !== null}
            onImageStyleChange={setImageStyle}
            initialStep={setupResume}
            onAccountChange={setAccount}
            onModeChange={(next) => {
              setMode(next)
              if (initialReference === null) {
                setReference(null)
              } else if (next === 'ai' || next === 'google_image') {
                setKind('url')
                setReference({ kind: 'url', id: initialReference.id, scraped: initialReference })
              }
              setScope('all')
              setGenerated(null)
            }}
            onSourceChange={(selected) => {
              // The tab is a source choice, not a scope change: the article scope survives a trip
              // through Instagram so switching back does not silently narrow the list.
              setKind(selected)
              setReference(null)
            }}
            onSlideCountChange={setSlideCount}
            onScopeChange={(nextScope) => {
              setScope(nextScope)
              // An article from the other edition is no longer on screen, so the pick it stood for
              // is gone too.
              setReference(null)
            }}
            // Picking a reference only records it. The setup's own Start is what leaves the dialog,
            // so the operator can step back and change the pick without losing it.
            onReferenceChange={(selected) => {
              setReference(selected)
              generation.reset()
            }}
            onStart={(result: SetupResult) => {
              // Manual work has no reference to generate from; it goes straight to the wizard.
              if (result.mode === 'manual' || result.reference === null) {
                setGenerated(null)
                setStage('wizard')

                return
              }

              setStage('ai-process')
              // A retry for the same reference reuses the draft it already saved; only a different
              // pick starts a new seed. Otherwise every retry leaves a second, empty draft behind.
              void generation.start(
                result.reference,
                draftContentId,
                imageStyle,
                result.mode === 'google_image' ? 'google_image' : 'ai'
              )
            }}
            onClose={leave}
            // Reload the page props in place, without leaving the setup: the picker must stay open
            // while the operator is choosing. `only` keeps it to the one list being browsed, and
            // the picker only renders once a source was picked, so `kind` is set by then.
            onRefreshed={onRefresh}
          />
        )}

        {stage === 'ai-process' && (
          <Dialog open disablePointerDismissal onOpenChange={(open) => !open && resumeSetup()}>
            <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
              <DialogTitle className='font-heading px-5 pt-5 text-2xl leading-8 font-semibold'>
                {t(mode === 'google_image' ? 'AI + Google Images' : 'Generate with AI')}
              </DialogTitle>
              <DialogDescription className='sr-only'>{t('Writing the draft from the chosen reference.')}</DialogDescription>
              <AiProcessView
                sourceTitle={sourceTitle}
                status={generation.status}
                error={generation.error}
                onDone={() => setStage('wizard')}
                onCancel={() => {
                  generation.reset()
                  resumeSetup()
                }}
                onRetry={() => {
                  generation.reset()
                  void generation.start(
                    reference,
                    draftContentId,
                    imageStyle,
                    mode === 'google_image' ? 'google_image' : 'ai'
                  )
                }}
              />
            </DialogContent>
          </Dialog>
        )}

        {stage === 'wizard' && (
          <Dialog open disablePointerDismissal onOpenChange={(open) => !open && leave()}>
            <CreateWizard
              embedded
              accounts={accounts}
              account={account}
              // The header names the active step from the whole flow, so the wizard continues one
              // journey instead of restarting the numbering at Media.
              flowLabels={flowSteps(isAiMode)}
              flowOffset={flowSetupCount(isAiMode)}
              initialDraft={wizardDraft}
              contentId={draftContentId}
              // An edited draft already has its pictures, so it opens on Detail and can step back to
              // Media; a fresh draft starts wherever its seed puts it.
              startAt={generated ? (initialDraft ? (initialStep ?? 1) : 0) : undefined}
              templates={allTemplates(customTemplates)}
              news={news}
              onClose={leave}
              onBack={resumeSetup}
            onSave={async (draft, submission) => {
              // The wizard's own finish: the media it collected (an upload preview, a news photo) is
              // sent to the server first, because the save payload only accepts public https URLs.
              const newsItem = news.find((item) => String(item.id) === draft.newsId) ?? null
              const newsSource = newsItem
                ? { source: newsItem.source, url: newsItem.url }
                : draft.newsSource
                  ? { source: draft.newsSource, url: draft.newsUrl }
                  : null
              const payload = buildSavePayload(draft, newsSource)
              const media = await uploadMedia(draft)
              const mediaUrls = media.slide_media_urls as (string | null)[]
              const expectedSlides = draft.format === 'Reels' ? 1 : Math.max(1, draft.media.length)
              const fingerprint = renderFingerprint(draft, newsSource?.source ?? null, mediaUrls)
              const existingRendered = Array.isArray(draft.renderedMediaUrls) ? draft.renderedMediaUrls : []
              const reuseRendered = draft.format !== 'Reels'
                && draft.renderedFingerprint === fingerprint
                && existingRendered.length === expectedSlides

              // Every Save draft must end with rendered media, otherwise Schedule/Publish from
              // Content has nothing to send. Reuse the last render when the inputs are unchanged.
              const [rendered, overlays, covers] = await Promise.all([
                reuseRendered
                  ? existingRendered
                  : renderSlides(draft, account, mediaUrls, newsSource?.source ?? null, allTemplates(customTemplates)),
                reuseRendered ? [] : uploadVideoOverlays(draft, account, newsSource?.source ?? null, allTemplates(customTemplates)),
                reuseRendered ? [] : uploadVideoCovers(draft)
              ])

              if (rendered.length !== expectedSlides) {
                throw new Error(t('Every slide needs a rendered image before this can be saved.'))
              }

              // A generated draft already exists on the server; the wizard fills that row rather than
              // leaving the seed behind as a second, invisible draft. The target carries the same
              // links the version holds: publishing checks the target's own media list.
              const body = {
                ...payload,
                ...media,
                slide_template_overlays: overlays,
                slide_covers: covers,
                targets: account
                  ? [
                      {
                        account_id: Number(account.id),
                        template_id: draft.templateId,
                        media_urls: media.slide_media_urls,
                        rendered_media_urls: rendered,
                        rendered_fingerprint: fingerprint
                      }
                    ]
                  : []
              }

              // These are JSON endpoints; Inertia's `router` expects a page back and renders a raw
              // JSON body when one fails. The draft is saved, then the operator lands on Content
              // with the new row among the drafts, which is where they would go to find it anyway.
              try {
                const saved = await apiRequest<{ data: { id: number } }>(
                  draftContentId === null ? 'POST' : 'PATCH',
                  draftContentId === null ? '/api/v1/contents' : `/api/v1/contents/${draftContentId}`,
                  body
                )
                const contentId = draftContentId ?? saved.data.id

                // Saving and going out are two steps: the row has to exist (and be ready) before
                // the server can queue a publication for it.
                if (submission.action === 'publish') {
                  await apiRequest('POST', '/api/v1/contents/publish', { ids: [contentId] })
                  toast.success(t('Publication queued.'))
                } else if (submission.action === 'schedule' && submission.scheduledAt) {
                  // The picker's value is wall-clock time in the operator's zone; the server stores UTC.
                  await apiRequest('POST', `/api/v1/contents/${contentId}/schedule`, {
                    scheduled_at: new Date(submission.scheduledAt).toISOString()
                  })
                  toast.success(t('Post scheduled.'))
                } else {
                  toast.success(t('Draft saved.'))
                }

                onSaved(contentId)
              } catch (caught) {
                // The draft is already saved, so a failed publication still leaves the operator
                // with their text instead of sending them back to an empty wizard.
                toast.error(caught instanceof Error ? caught.message : t('The draft could not be saved.'))
              }
            }}
            />
          </Dialog>
        )}
    </>
  )
}

export default CreateFlow

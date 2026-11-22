import { useState } from 'react'

import { toast } from 'sonner'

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
  isSlideTemplateEnabled,
  renderFingerprint,
  slidesFor
} from '@/lib/wizard'
import { snapshotSlide, snapshotTemplateOverlay } from '@/lib/slide-snapshot'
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
import { captureVideoCover } from '@/lib/video'
import type { InstagramAccount, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'
import type { WizardDraft, WizardMedia, WizardReference, WizardSavePayload, WizardStep } from '@/types/wizard'

export type CreateFlowProps = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
  customTemplates?: NarviaTemplate[]
  initialDraftId: number | null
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
 * A local picture as a file the server accepts.
 *
 * Everything the wizard holds locally is already a photograph, except the seeded sample art, which
 * is SVG. SVG is refused by the upload endpoint because it runs script on this origin, so it is
 * drawn to a canvas and sent as JPEG instead.
 */
const blobForUpload = async (url: string, name: string): Promise<Blob> => {
  const blob = await (await fetch(url)).blob()

  if (blob.type !== 'image/svg+xml') {
    return blob
  }

  const image = new Image()
  image.src = url
  await image.decode()

  const canvas = document.createElement('canvas')
  canvas.width = image.naturalWidth
  canvas.height = image.naturalHeight
  canvas.getContext('2d')?.drawImage(image, 0, 0)

  return new Promise((resolve, reject) =>
    canvas.toBlob(
      (jpeg) => (jpeg ? resolve(jpeg) : reject(new Error(`${name} could not be converted.`))),
      'image/jpeg',
      0.9
    )
  )
}

/**
 * Send every locally held picture to the server and answer with the URLs the payload may carry.
 *
 * A photo the operator dropped in is a `blob:` preview and a seeded one may be a relative path; the
 * save request accepts neither, so both are uploaded here. A URL that is already absolute https —
 * a drawn slide, a publisher's photo — is passed through untouched.
 */
const uploadMedia = async (
  draft: WizardDraft
): Promise<Pick<WizardSavePayload, 'media_url' | 'slide_media_urls'>> => {
  const urls = await Promise.all(
    draft.media.map(async (item) => {
      if (item.url.startsWith('https://')) {
        return item.url
      }

      const body = new FormData()

      if (item.kind === 'video' && item.file) {
        // The reel is the video itself; converting it through the image canvas would drop the audio
        // and the motion.
        body.append('file', item.file, item.name)
      } else {
        body.append('file', await blobForUpload(item.url, item.name), `${item.name}.jpg`)
      }

      const uploaded = await fetch('/api/v1/media', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read.
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        body
      })

      if (!uploaded.ok) {
        throw new Error(item.kind === 'video' ? 'The video could not be uploaded.' : 'The photo could not be uploaded.')
      }

      return ((await uploaded.json()) as { data: { url: string } }).data.url
    })
  )

  return { media_url: urls[0] ?? null, slide_media_urls: urls }
}

/** Copy a picture from another host onto this origin, so the export canvas can read it. */
const proxied = async (url: string | null): Promise<string | null> => {
  // The caller passes uploaded https URLs; anything else (a blob: preview) is not fetchable by the
  // server and would be refused by the endpoint's own rule.
  if (url === null || !/^https?:\/\//i.test(url) || url.startsWith(window.location.origin)) {
    return url
  }

  const response = await fetch('/api/v1/media/proxy', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body: JSON.stringify({ url })
  })

  if (!response.ok) {
    throw new Error('A picture on the slide could not be read.')
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}

/** Send one PNG to the server and answer its public URL. */
const uploadBlob = async (blob: Blob, name: string): Promise<string> => {
  const body = new FormData()

  body.append('file', blob, name)

  const response = await fetch('/api/v1/media', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body
  })

  if (!response.ok) {
    throw new Error('A rendered slide could not be uploaded.')
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}

/**
 * Draw every slide of the draft as the template shows it and answer their public URLs.
 *
 * This is the picture Instagram actually receives: the canvas, not the photograph underneath it.
 * A slide is drawn with the same role the wizard gave it — cover, content slide, or the closing
 * call to action — so the published carousel is the one the operator approved.
 */
const renderSlides = async (
  draft: WizardDraft,
  account: InstagramAccount | null,
  mediaUrls: (string | null)[],
  newsSource: string | null,
  templates: NarviaTemplate[]
): Promise<string[]> => {
  const reel = draft.format === 'Reels'
  const total = reel ? 1 : Math.max(1, draft.media.length)
  const handle = account?.handle ? `@${account.handle.replace(/^@/, '')}` : ''

  let reelCover: string | null = reel ? await proxied(draft.media[0]?.coverUrl ?? null) : null

  if (reel && reelCover === null) {
    try {
      reelCover = await captureVideoCover(draft.media[0]?.url ?? '', draft.aspect)
    } catch {
      // The template backdrop still gives the cover a designed ground.
      reelCover = null
    }
  }

  try {
    const imageUrls = reel
      ? [reelCover]
      : await Promise.all(
          Array.from({ length: total }, async (_, index) => {
            const media = draft.media[index]

            if (media?.kind === 'video') {
              // A video cannot enter the image proxy. Prefer its poster. Capturing a frame from a
              // cross-origin Instagram video would taint the canvas before snapshot; only capture
              // from a local/blob video that the browser already owns.
              const localVideo = media.url.startsWith('blob:') || media.url.startsWith(window.location.origin)
              const cover = media.coverUrl ?? (localVideo ? await captureVideoCover(media.url, draft.aspect) : null)

              if (cover === null) {
                throw new Error('The video needs a cover image before this slide can be rendered.')
              }

              return proxied(cover)
            }

            return proxied(mediaUrls[index] ?? media?.url ?? null)
          })
        )

    // Snapshot and upload each slide independently; the previous serial loop made a carousel wait
    // for every image before starting the next one.
    return await Promise.all(
      Array.from({ length: total }, async (_, index) => {
        const cover = index === 0
        const closing = draft.format === 'Carousel' && index === total - 1
        const row = draft.slides[index] ?? null
        const media = draft.media[index]
        const blob = await snapshotSlide({
          aspect: draft.aspect,
          templateId: draft.templateId,
          slideIndex: index,
          slideCount: draft.media.length,
          showSource: draft.showSource,
          newsSource,
          imageUrl: imageUrls[index] ?? null,
          framing: media?.framing ?? DEFAULT_FRAMING,
          category: draft.category || 'BERITA',
          headline: cover || closing ? draft.headline : (row?.headline ?? ''),
          body: cover ? draft.opening : (row?.body ?? ''),
          handle,
          textStyle: draft.textStyle,
          role: closing ? 'cta' : cover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content',
          templateEnabled: isSlideTemplateEnabled(row),
          customConfig: (templates.find((entry) => entry.id === draft.templateId) ?? templates[0])?.customConfig ?? null
        })

        return uploadBlob(blob, `slide-${index + 1}.png`)
      })
    )
  } catch (caught) {
    // Publishing cannot fall back to the photographs: the server requires rendered slides or it
    // refuses the publication. Stop before the save so the draft's existing render is not erased.
    throw caught instanceof Error ? caught : new Error('The slides could not be drawn.')
  }
}

/**
 * Draw the template alone, without the video frame, for every video slide.
 *
 * The publish renderer overlays these transparent PNGs after it crops and clips the video. Image
 * slides keep `null` so the array stays positional.
 */
const uploadVideoOverlays = async (
  draft: WizardDraft,
  account: InstagramAccount | null,
  newsSource: string | null,
  templates: NarviaTemplate[]
): Promise<(string | null)[]> => {
  const handle = account?.handle ? `@${account.handle.replace(/^@/, '')}` : ''

  return Promise.all(
    draft.media.map(async (media, index) => {
      if (media.kind !== 'video' || !isSlideTemplateEnabled(draft.slides[index])) {
        return null
      }

      const row = draft.slides[index] ?? null
      const cover = index === 0
      const closing = draft.format === 'Carousel' && index === draft.media.length - 1
      const blob = await snapshotTemplateOverlay({
        aspect: draft.aspect,
        templateId: draft.templateId,
        slideIndex: index,
        slideCount: draft.media.length,
        showSource: draft.showSource,
        newsSource,
        category: draft.category || 'BERITA',
        headline: cover || closing ? draft.headline : (row?.headline ?? ''),
        body: cover ? draft.opening : (row?.body ?? ''),
        handle,
        textStyle: draft.textStyle,
        role: closing ? 'cta' : cover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content',
        customConfig: (templates.find((entry) => entry.id === draft.templateId) ?? templates[0])?.customConfig ?? null
      })

      return uploadBlob(blob, `overlay-${index + 1}.png`)
    })
  )
}

/**
 * Upload the raw first frame of every video, without the template.
 *
 * The preview card draws the template itself, so it needs the frame underneath, not the rendered
 * cover that already contains the design. `null` keeps the array positional for image slides.
 */
const uploadVideoCovers = async (draft: WizardDraft): Promise<(string | null)[]> =>
  Promise.all(
    draft.media.map(async (media, index) => {
      if (media.kind !== 'video' || !media.coverUrl) {
        return null
      }

      if (media.coverUrl.startsWith('https://')) {
        return media.coverUrl
      }

      return uploadBlob(await blobForUpload(media.coverUrl, `cover-${index + 1}`), `cover-${index + 1}.png`)
    })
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
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read.
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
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
  onClose,
  onRefresh,
  onSaved
}: CreateFlowProps) => {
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
  const [mode, setMode] = useState<CreateMode | null>(null)
  /** Which setup question the wizard's Prev returns to. */
  const [setupResume, setSetupResume] = useState<SetupStep>('account')
  // Null until the operator picks one: the source step must open with nothing selected, or Next
  // would carry a reply they never gave.
  const [kind, setKind] = useState<ReferenceKind | null>(null)
  const [reference, setReference] = useState<WizardReference>(null)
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

  /** The wizard's Media step is the setup's next question, not a restart at Account. */
  const resumeSetup = () => {
    setSetupResume(mode === 'manual' ? 'how' : mode === 'ai' ? 'reference' : 'account')
    setStage('setup')
  }

  const sourceTitle =
    (reference?.kind === 'news'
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
        category: ai.category ?? seed.category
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
            onImageStyleChange={setImageStyle}
            initialStep={setupResume}
            onAccountChange={setAccount}
            onModeChange={(next) => {
              setMode(next)
              setReference(null)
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
              void generation.start(result.reference, draftContentId, imageStyle)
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
                Generate with AI
              </DialogTitle>
              <DialogDescription className='sr-only'>Writing the draft from the chosen reference.</DialogDescription>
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
                  void generation.start(reference, draftContentId)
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
              flowLabels={flowSteps(mode === 'ai')}
              flowOffset={flowSetupCount(mode === 'ai')}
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
                throw new Error('Every slide needs a rendered image before this can be saved.')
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
                }

                if (submission.action === 'schedule' && submission.scheduledAt) {
                  // The picker's value is wall-clock time in the operator's zone; the server stores UTC.
                  await apiRequest('POST', `/api/v1/contents/${contentId}/schedule`, {
                    scheduled_at: new Date(submission.scheduledAt).toISOString()
                  })
                }

                onSaved(contentId)
              } catch (caught) {
                // The draft is already saved, so a failed publication still leaves the operator
                // with their text instead of sending them back to an empty wizard.
                toast.error(caught instanceof Error ? caught.message : 'The draft could not be saved.')
              }
            }}
            />
          </Dialog>
        )}
    </>
  )
}

export default CreateFlow

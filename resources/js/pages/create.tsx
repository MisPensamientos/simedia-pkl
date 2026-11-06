import { useMemo, useState } from 'react'

import { Link, router, usePage } from '@inertiajs/react'
import { ArrowLeftIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateAiProcessDialog from '@/components/simedia/create/CreateAiProcessDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreatePickDialog from '@/components/simedia/create/CreatePickDialog'
import CreateSourceDialog, { type ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'
import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import {
  DEFAULT_FRAMING,
  buildSavePayload,
  carouselSlideCount,
  draftSeedForReference,
  formatForMediaCount,
  slidesFor
} from '@/lib/wizard'
import { useAiGeneration } from '@/lib/use-ai-generation'
import { TEMPLATES } from '@/configs/templates'
import type { InstagramAccount, InstagramPost, NewsItem } from '@/types/narvia-types'
import type { WizardDraft, WizardMedia, WizardReference, WizardSavePayload } from '@/types/wizard'

type CreatePageProps = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
}

type Stage = 'account' | 'mode' | 'source' | 'pick' | 'ai-process' | 'wizard'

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

      body.append('file', await blobForUpload(item.url, item.name), `${item.name}.jpg`)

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
        throw new Error('The photo could not be uploaded.')
      }

      return ((await uploaded.json()) as { data: { url: string } }).data.url
    })
  )

  return { media_url: urls[0] ?? null, slide_media_urls: urls }
}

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
const CreatePage = () => {
  const { accounts, news, instagramPosts } = usePage<CreatePageProps>().props
  // Editing an existing draft: the Content page stashed it under this id and sent the operator here
  // with `?draft=<id>`. Read once, so a later visit that only changes state does not re-seed.
  const editId = useMemo(() => new URLSearchParams(window.location.search).get('draft'), [])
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

  const [stage, setStage] = useState<Stage>(initialDraft ? 'wizard' : 'account')
  const [account, setAccount] = useState<InstagramAccount | null>(() => {
    if (!initialDraft) {
      return null
    }

    return accounts.find((entry) => entry.handle === initialDraft.accountName) ?? accounts[0] ?? null
  })
  const [kind, setKind] = useState<ReferenceKind>('news')
  const [reference, setReference] = useState<WizardReference>(null)
  const [slideCount, setSlideCount] = useState(1)
  const [scope, setScope] = useState<'national' | 'local'>('national')
  const [generated, setGenerated] = useState<Partial<WizardDraft> | null>(initialDraft)
  const [draftContentId, setDraftContentId] = useState<number | null>(null)

  const leave = () => {
    window.history.back()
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
      const drawn = mediaFromGenerated(ai.mediaUrls ?? [])
      const media = drawn.length > 0 ? drawn : (seed.media ?? [])
      const format = formatForMediaCount(media.length)
      const slides = slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))

      setGenerated({
        ...seed,
        // The seed row already carries the account's template; the wizard must agree with it, or
        // the preview draws one design while the saved target holds another.
        templateId: account?.template_id ?? null,
        media,
        format,
        slideCount: Math.max(1, media.length),
        slides: slidesFromSeed({ slides }, ai.slideHeadlines ?? [], ai.slideBodies),
        headline: ai.headline ?? seed.headline,
        opening: ai.opening ?? seed.opening,
        caption: ai.caption ?? seed.caption,
        hashtags: ai.hashtags ?? seed.hashtags,
        category: ai.category ?? seed.category
      })
    }
  })

  return (
    <main className='bg-muted/40 flex min-h-svh flex-col px-4 py-6'>
      <div className='mx-auto mb-4 flex w-full max-w-4xl items-center gap-2'>
        <Link href='/simedia/content' className='text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm'>
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
          Back to content
        </Link>
      </div>

      <div className='flex flex-1 items-start justify-center'>
        {stage === 'account' && (
          <CreateAccountDialog
            accounts={accounts}
            onBack={leave}
            onClose={leave}
            onConfirm={(selected) => {
              setAccount(selected)
              setStage('mode')
            }}
          />
        )}

        {stage === 'mode' && (
          <CreateModeDialog
            onSelect={(mode: CreateMode) => {
              setReference(null)
              setScope('national')
              setGenerated(null)
              setStage(mode === 'ai' ? 'source' : 'wizard')
            }}
            onClose={leave}
          />
        )}

        {stage === 'source' && (
          <CreateSourceDialog
            onSelect={(selected, count, nextScope) => {
              setKind(selected)
              setSlideCount(count)
              setScope(nextScope)
              setStage('pick')
            }}
            onBack={() => setStage('mode')}
            onClose={leave}
          />
        )}

        {stage === 'pick' && (
          <CreatePickDialog
            kind={kind}
            scope={scope}
            location={account?.location ?? null}
            news={news}
            posts={instagramPosts}
            onConfirm={(selected) => {
              setReference(selected)
              generation.reset()

              if (!selected) {
                setGenerated(null)
                setStage('wizard')

                return
              }

              setStage('ai-process')
              // A retry for the same reference reuses the draft it already saved; only a different
              // pick starts a new seed. Otherwise every retry leaves a second, empty draft behind.
              void generation.start(selected, draftContentId)
            }}
            onBack={() => setStage('source')}
            onClose={leave}
            // Reload the page props in place, without leaving the stage: the picker must stay open
            // while the operator is choosing. `only` keeps it to the news list.
            onRefreshed={() => router.reload({ only: kind === 'news' ? ['news'] : ['instagramPosts'] })}
          />
        )}

        {stage === 'ai-process' && (
          <CreateAiProcessDialog
            sourceTitle={sourceTitle}
            status={generation.status}
            error={generation.error}
            onDone={() => setStage('wizard')}
            onCancel={() => {
              generation.reset()
              setStage('pick')
            }}
            onRetry={() => {
              generation.reset()
              void generation.start(reference, draftContentId)
            }}
          />
        )}

        {stage === 'wizard' && (
          <CreateWizard
            accounts={accounts}
            account={account}
            initialDraft={generated ?? draftSeedForReference(reference, news, instagramPosts)}
            // An edited draft already has its pictures, so it opens on Detail and can step back to
            // Media; a fresh draft starts wherever its seed puts it.
            startAt={generated ? (initialDraft ? 1 : 0) : undefined}
            templates={TEMPLATES}
            news={news}
            onClose={leave}
            onBack={() => setStage(reference ? 'pick' : 'mode')}
            onSave={async (draft, submission) => {
              // The wizard's own finish: the media it collected (an upload preview, a news photo) is
              // sent to the server first, because the save payload only accepts public https URLs.
              const newsItem = news.find((item) => String(item.id) === draft.newsId) ?? null
              const payload = buildSavePayload(
                draft,
                newsItem ? { source: newsItem.source, url: newsItem.url } : null
              )
              const media = await uploadMedia(draft)

              // A generated draft already exists on the server; the wizard fills that row rather than
              // leaving the seed behind as a second, invisible draft. The target carries the same
              // links the version holds: publishing checks the target's own media list.
              const body = {
                ...payload,
                ...media,
                targets: account
                  ? [
                      {
                        account_id: Number(account.id),
                        template_id: draft.templateId,
                        media_urls: media.slide_media_urls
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

                router.visit('/simedia/content')
              } catch (caught) {
                // The draft is already saved, so a failed publication still leaves the operator
                // with their text instead of sending them back to an empty wizard.
                toast.error(caught instanceof Error ? caught.message : 'The draft could not be saved.')
              }
            }}
          />
        )}
      </div>
    </main>
  )
}

export default CreatePage

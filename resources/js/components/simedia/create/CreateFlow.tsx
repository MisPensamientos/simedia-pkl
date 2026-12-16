import { useEffect, useRef, useState } from 'react'

import { CheckCircleIcon, ClockIcon, SpinnerGapIcon, TrayIcon, XCircleIcon, XIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import AiProcessView from '@/components/simedia/create/AiProcessView'
import {
  CONTENT_BANK_ACCOUNT_ID,
  assignmentKey,
  type ArticleScopeFilter,
  type DraftAssignment
} from '@/components/simedia/create/CreatePickDialog'
import CreateSetupDialog, { type CreateStance, type SetupResult, type SetupStep } from '@/components/simedia/create/CreateSetupDialog'
import type { AutoPublishMode, UploadedBatchMedia } from '@/components/simedia/create/CreateUploadStep'
import CreateWizard, { type MultiDraftEntry, type MultiDraftSaveItem } from '@/components/simedia/wizard/CreateWizard'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { ScrollArea } from '@/components/ui/scroll-area'
import type { CreateMode } from '@/components/simedia/create/CreateModeDialog'
import type { BatchRun } from '@/components/simedia/batch/types'
import { batchStatusLabel } from '@/components/simedia/batch/BatchProgressView'
import type { ReferenceKind, ScrapedReference, WizardDraft, WizardMedia, WizardReference, WizardStep, WizardSubmission } from '@/types/wizard'
import {
  DEFAULT_FRAMING,
  buildSavePayload,
  carouselSlideCount,
  draftFromContent,
  draftSeedForReference,
  flowSetupCount,
  flowSteps,
  formatForMediaCount,
  renderFingerprint,
  slidesFor
} from '@/lib/wizard'
import { aiProcessProgress } from '@/lib/ai-process'
import { renderSlides, uploadMedia, uploadVideoCovers, uploadVideoOverlays } from '@/lib/draft-export'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { apiRequest } from '@/lib/http'
import { useAiGeneration } from '@/lib/use-ai-generation'
import { useBatchRun } from '@/hooks/use-batch-run'
import { TEMPLATES } from '@/configs/templates'
import { cn } from '@/lib/utils'
import type { InstagramAccount, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'

const allTemplates = (custom: NarviaTemplate[]): NarviaTemplate[] => {
  const byId = new Map(custom.map((template) => [template.id, template]))

  for (const template of TEMPLATES) {
    if (!byId.has(template.id)) {
      byId.set(template.id, template)
    }
  }

  return [...byId.values()]
}

export type BackgroundGenerationStatus = {
  state: 'running' | 'completed' | 'partial' | 'failed'
  label: string
  progress: number
}

export type CreateFlowProps = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
  customTemplates?: NarviaTemplate[]
  initialDraftId: number | null
  initialReference?: ScrapedReference | null
  hidden?: boolean
  onClose: () => void
  onMinimize?: () => void
  onBackgroundStatusChange?: (status: BackgroundGenerationStatus | null) => void
  onRefresh: () => void
  onSaved: (contentId: number) => void
}

type Stage = 'setup' | 'ai-process' | 'batch-process' | 'wizard'

/**
 * Overlay the model's slide copy onto the seeded slides.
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

const batchItemIcon = (status: string) => {
  if (status === 'completed') return <CheckCircleIcon aria-hidden='true' className='text-primary size-4 shrink-0' weight='bold' />
  if (status === 'failed') return <XCircleIcon aria-hidden='true' className='text-destructive size-4 shrink-0' weight='bold' />
  if (status === 'running') return <SpinnerGapIcon aria-hidden='true' className='text-primary size-4 shrink-0 animate-spin' />
  return <ClockIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />
}

/**
 * Create flow: supports both single-post creation and multi-account / multi-reference batch
 * creation in one unified journey, opening generated results directly in CreateWizard.
 */
export const CreateFlow = ({
  accounts,
  news,
  instagramPosts,
  customTemplates = [],
  initialDraftId,
  initialReference = null,
  hidden = false,
  onClose,
  onMinimize,
  onBackgroundStatusChange,
  onRefresh,
  onSaved
}: CreateFlowProps) => {
  const { t, tText } = useLocale()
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
  const [selectedAccounts, setSelectedAccounts] = useState<InstagramAccount[]>(() => {
    if (!initialDraft) {
      return []
    }

    const handle = initialDraft.accountName?.trim() ?? ''
    if (handle === '') {
      return []
    }

    const matched = accounts.find((entry) => entry.handle === handle) ?? null

    return matched ? [matched] : []
  })
  const [contentBank, setContentBank] = useState<boolean>(() => {
    if (!initialDraft) {
      return false
    }

    return (initialDraft.accountName?.trim() ?? '') === ''
  })
  const [mode, setMode] = useState<CreateMode | null>(initialReference ? 'ai' : null)
  const [stance, setStance] = useState<CreateStance>('neutral')
  const [setupResume, setSetupResume] = useState<SetupStep>('account')
  const [kind, setKind] = useState<ReferenceKind | null>(initialReference ? 'url' : null)
  const [assignments, setAssignments] = useState<DraftAssignment[]>([])
  const presetReference: WizardReference = initialReference
    ? { kind: 'url', id: initialReference.id, scraped: initialReference }
    : null
  const [slideCount, setSlideCount] = useState(1)
  const [imageStyle, setImageStyle] = useState<string | null>(null)
  const [customInstructions, setCustomInstructions] = useState('')
  const [uploadedMedia, setUploadedMedia] = useState<UploadedBatchMedia[]>([])
  const [uploadTitle, setUploadTitle] = useState('')
  const [uploadContext, setUploadContext] = useState('')
  const [applyTemplate, setApplyTemplate] = useState(false)
  const [autoPublishMode, setAutoPublishMode] = useState<AutoPublishMode>('review')
  const [staggerMinutes, setStaggerMinutes] = useState<number>(10)
  const [uploadingMedia, setUploadingMedia] = useState(false)
  const [autoDelivering, setAutoDelivering] = useState(false)
  const [autoDeliverProgress, setAutoDeliverProgress] = useState<{ done: number; total: number } | null>(null)
  const autoDeliveredBatchIdRef = useRef<number | null>(null)
  const [scope, setScope] = useState<ArticleScopeFilter>('all')
  const [generated, setGenerated] = useState<Partial<WizardDraft> | null>(initialDraft)
  const [multiDrafts, setMultiDrafts] = useState<MultiDraftEntry[] | null>(null)
  const [draftContentId, setDraftContentId] = useState<number | null>(() => {
    const id = Number(editId)

    return Number.isInteger(id) && id > 0 ? id : null
  })

  const primaryAccount = contentBank
    ? null
    : ((assignments[0] ? selectedAccounts.find((entry) => entry.id === assignments[0].accountId) : null) ??
        selectedAccounts[0] ??
        null)
  const primaryReference: WizardReference = assignments[0]?.reference ?? presetReference
  const isAiMode = mode === 'ai' || mode === 'google_image' || mode === 'upload'

  const leave = () => {
    onClose()
  }

  const resumeSetup = () => {
    setSetupResume(mode === 'manual' || initialReference !== null ? 'how' : isAiMode ? 'reference' : 'account')
    resetBatch()
    setStage('setup')
  }

  const sourceTitle =
    (primaryReference?.kind === 'url'
      ? primaryReference.scraped.title
      : primaryReference?.kind === 'news'
        ? news.find((item) => String(item.id) === primaryReference.id)?.title
        : instagramPosts.find((post) => String(post.id) === primaryReference?.id)?.headline) ?? ''

  const generation = useAiGeneration({
    accountId: primaryAccount === null ? null : Number(primaryAccount.id),
    templateId: primaryAccount?.template_id ?? null,
    news,
    posts: instagramPosts,
    reference: primaryReference,
    slideCount,
    onContentCreated: setDraftContentId,
    onGenerated: (draft) => {
      const seed = draftSeedForReference(primaryReference, news, instagramPosts)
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

      const isReel = seed.format === 'Reels' && (ai.mediaUrls?.length ?? 0) <= 1
      const seedMediaList = seed.media ?? []
      const mergedFromAi = (ai.mediaUrls ?? []).flatMap((url, index): WizardMedia[] => {
        const seeded = seedMediaList[index]

        if (seeded && seeded.kind === 'video') {
          return [seeded]
        }

        if (url === null) {
          return seeded ? [seeded] : []
        }

        return [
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
      })
      const media = isReel ? seedMediaList : mergedFromAi.length > 0 ? mergedFromAi : seedMediaList
      const format = isReel ? 'Reels' : formatForMediaCount(media.length)
      const slides = slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))

      setGenerated({
        ...seed,
        accountName: primaryAccount?.handle ?? seed.accountName ?? '',
        templateId: primaryAccount?.template_id ?? null,
        media,
        format,
        aspect: isReel ? '9/16' : '4/5',
        slideCount: Math.max(1, media.length),
        slides: slidesFromSeed({ slides }, ai.slideHeadlines ?? [], ai.slideBodies),
        headline: ai.headline ?? seed.headline,
        opening: ai.opening ?? seed.opening,
        caption: ai.caption ?? seed.caption,
        hashtags: ai.hashtags ?? seed.hashtags,
        category: ai.category ?? seed.category,
        selectedVersionId: ai.versionId !== undefined ? String(ai.versionId) : null
      })
    }
  })

  const openBatchInWizard = (run: BatchRun) => {
    const entries: MultiDraftEntry[] = (run.items ?? []).flatMap((item) => {
      if (!item.content) {
        return []
      }

      const isContentBankItem = item.account.id === null
      const matchedAccount = isContentBankItem
        ? null
        : (accounts.find((entry) => Number(entry.id) === item.account.id) ??
            selectedAccounts.find((entry) => entry.handle === item.account.handle) ??
            primaryAccount)

      if (!isContentBankItem && !matchedAccount) {
        return []
      }

      const seedDraft = draftFromContent(item.content, matchedAccount?.handle ?? '')

      return [
        {
          contentId: item.content.id,
          account: matchedAccount,
          label: item.reference_label ?? item.content.title ?? matchedAccount?.handle ?? t('Content Bank'),
          draft: {
            ...seedDraft,
            templateId: seedDraft.templateId ?? matchedAccount?.template_id ?? null,
            imageStyle: imageStyle ?? seedDraft.imageStyle ?? 'photo'
          }
        }
      ]
    })

    if (entries.length === 0) {
      return
    }

    setMultiDrafts(entries)
    setStage('wizard')
  }

  const buildWizardEntriesFromBatch = (run: BatchRun): MultiDraftEntry[] =>
    (run.items ?? []).flatMap<MultiDraftEntry>((item) => {
      if (item.status !== 'completed' || !item.content) {
        return []
      }

      const isContentBankItem = item.account.id === null
      const matchedAccount = isContentBankItem
        ? null
        : (accounts.find((entry) => Number(entry.id) === item.account.id) ??
            selectedAccounts.find((entry) => entry.handle === item.account.handle) ??
            primaryAccount)

      if (!isContentBankItem && !matchedAccount) {
        return []
      }

      const seedDraft = draftFromContent(item.content, matchedAccount?.handle ?? '')

      return [
        {
          contentId: item.content.id,
          account: matchedAccount,
          label: item.reference_label ?? item.content.title ?? matchedAccount?.handle ?? t('Content Bank'),
          draft: {
            ...seedDraft,
            templateId: seedDraft.templateId ?? matchedAccount?.template_id ?? null,
            imageStyle: imageStyle ?? seedDraft.imageStyle ?? 'photo'
          }
        }
      ]
    })

  const handleBatchCompleted = (run: BatchRun) => {
    const modeSetting = run.auto_publish_mode ?? 'review'

    if (modeSetting !== 'publish' && modeSetting !== 'stagger') {
      openBatchInWizard(run)

      return
    }

    if (autoDeliveredBatchIdRef.current === run.id) {
      return
    }
    autoDeliveredBatchIdRef.current = run.id

    const entries = buildWizardEntriesFromBatch(run).filter((entry) => entry.account !== null)
    if (entries.length === 0) {
      openBatchInWizard(run)

      return
    }

    void (async () => {
      setAutoDelivering(true)
      setAutoDeliverProgress({ done: 0, total: entries.length })

      try {
        const savedIds: number[] = []
        const gapMinutes = Math.max(1, run.stagger_minutes ?? staggerMinutes ?? 10)
        const baseTimeMs = Date.now() + 2 * 60_000

        for (let idx = 0; idx < entries.length; idx++) {
          const entry = entries[idx]
          const seed = entry.draft
          const fullDraft: WizardDraft = {
            sourceMode: seed.sourceMode ?? 'manual',
            newsId: seed.newsId ?? null,
            newsSource: seed.newsSource ?? '',
            newsUrl: seed.newsUrl ?? '',
            renderedMediaUrls: seed.renderedMediaUrls ?? [],
            renderedFingerprint: seed.renderedFingerprint ?? '',
            accountName: entry.account?.handle ?? seed.accountName ?? '',
            title: seed.title ?? entry.label,
            category: seed.category ?? '',
            showCategory: seed.showCategory ?? true,
            format: seed.format ?? 'Single Image',
            aspect: seed.aspect ?? (seed.format === 'Reels' ? '9/16' : '4/5'),
            slideCount: seed.slideCount ?? Math.max(1, seed.media?.length ?? 1),
            media: seed.media ?? [],
            slides: (seed.slides ?? []).map((slide) => ({
              ...slide,
              templateEnabled: run.apply_template === false ? false : (slide.templateEnabled ?? true)
            })),
            templateId: seed.templateId ?? entry.account?.template_id ?? null,
            textStyle: seed.textStyle ?? DEFAULT_TEXT_STYLE,
            versions: seed.versions ?? [],
            selectedVersionId: seed.selectedVersionId ?? null,
            headline: seed.headline ?? entry.label,
            opening: seed.opening ?? '',
            caption: seed.caption ?? '',
            hashtags: seed.hashtags ?? '',
            photoCredit: seed.photoCredit ?? '',
            showSource: seed.showSource ?? false,
            creditInCaption: seed.creditInCaption ?? false,
            imageStyle: seed.imageStyle ?? null,
            schedule: seed.schedule ?? { enabled: false, date: '', time: '' }
          }

          const savedId = await persistDraft(fullDraft, entry.account, entry.contentId)
          savedIds.push(savedId)

          if (modeSetting === 'stagger') {
            const scheduledAt = new Date(baseTimeMs + idx * gapMinutes * 60_000).toISOString()
            await apiRequest('POST', `/api/v1/contents/${savedId}/schedule`, {
              scheduled_at: scheduledAt
            })
          }

          setAutoDeliverProgress({ done: idx + 1, total: entries.length })
        }

        if (modeSetting === 'publish' && savedIds.length > 0) {
          await apiRequest('POST', '/api/v1/contents/publish', { ids: savedIds })
          toast.success(t('{count} publications queued.', { count: savedIds.length }))
        } else if (modeSetting === 'stagger' && savedIds.length > 0) {
          toast.success(t('{count} posts scheduled (every {minutes} min).', { count: savedIds.length, minutes: gapMinutes }))
        }

        if (savedIds[0] !== undefined) {
          onSaved(savedIds[0])
        } else {
          onClose()
        }
      } catch (caught) {
        toast.error(
          caught instanceof Error
            ? caught.message
            : t('Auto-posting failed. Opening drafts in the editor so you can retry.')
        )
        openBatchInWizard(run)
      } finally {
        setAutoDelivering(false)
        setAutoDeliverProgress(null)
      }
    })()
  }

  const {
    batchRun,
    batchError,
    retryingBatch,
    startBatch: triggerBatch,
    retryFailedBatch,
    resetBatch
  } = useBatchRun({
    active: stage === 'batch-process',
    news,
    instagramPosts,
    onCompleted: handleBatchCompleted,
    messages: {
      pollError: t('Could not check batch progress.'),
      startError: t('The batch could not be started.'),
      retryError: t('Could not retry failed drafts.')
    }
  })

  const startBatch = async (result: SetupResult) => {
    setMultiDrafts(null)
    setStage('batch-process')
    await triggerBatch(result)
  }

  const persistDraft = async (
    draft: WizardDraft,
    targetAccount: InstagramAccount | null,
    targetContentId: number | null
  ): Promise<number> => {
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
    const templates = allTemplates(customTemplates)

    const [rendered, overlays, covers] = await Promise.all([
      reuseRendered
        ? existingRendered
        : renderSlides(draft, targetAccount, mediaUrls, newsSource?.source ?? null, templates),
      reuseRendered ? [] : uploadVideoOverlays(draft, targetAccount, newsSource?.source ?? null, templates),
      reuseRendered ? [] : uploadVideoCovers(draft)
    ])

    if (rendered.length !== expectedSlides) {
      throw new Error(t('Every slide needs a rendered image before this can be saved.'))
    }

    const body = {
      ...payload,
      ...media,
      slide_template_overlays: overlays,
      slide_covers: covers,
      targets: targetAccount
        ? [
            {
              account_id: Number(targetAccount.id),
              template_id: draft.templateId,
              media_urls: media.slide_media_urls,
              rendered_media_urls: rendered,
              rendered_fingerprint: fingerprint
            }
          ]
        : []
    }

    const saved = await apiRequest<{ data: { id: number } }>(
      targetContentId === null ? 'POST' : 'PATCH',
      targetContentId === null ? '/api/v1/contents' : `/api/v1/contents/${targetContentId}`,
      body
    )

    return targetContentId ?? saved.data.id
  }

  const wizardSeed = generated ?? draftSeedForReference(primaryReference, news, instagramPosts)
  const wizardStyle = imageStyle ?? wizardSeed.imageStyle ?? 'photo'
  const wizardDraft = primaryAccount
    ? { ...wizardSeed, accountName: primaryAccount.handle, imageStyle: wizardStyle }
    : { ...wizardSeed, imageStyle: wizardStyle }

  const batchCompletedCount = batchRun
    ? (batchRun.items ? batchRun.items.filter((item) => item.status === 'completed').length : batchRun.completed)
    : 0
  const batchFailedCount = batchRun
    ? (batchRun.items ? batchRun.items.filter((item) => item.status === 'failed').length : batchRun.failed)
    : 0
  const batchPercentage = batchRun && batchRun.total > 0
    ? Math.round(((batchCompletedCount + batchFailedCount) / batchRun.total) * 100)
    : 0
  const batchRunning = batchRun === null || ['queued', 'running'].includes(batchRun.status)

  useEffect(() => {
    if (!onBackgroundStatusChange) {
      return
    }

    if (stage === 'ai-process') {
      if (generation.status === 'failed') {
        onBackgroundStatusChange({
          state: 'failed',
          label: t('Draft generation failed'),
          progress: 0
        })
      } else if (generation.status === 'completed') {
        onBackgroundStatusChange({
          state: 'completed',
          label: t('Draft ready'),
          progress: 100
        })
      } else {
        onBackgroundStatusChange({
          state: 'running',
          label:
            generation.activeStage === 3 && generation.imageProgress && generation.imageProgress.total > 0
              ? t(mode === 'google_image' ? 'Finding Google images ({completed}/{total})' : 'Drawing images ({completed}/{total})', {
                  completed: generation.imageProgress.completed,
                  total: generation.imageProgress.total
                })
              : t('Generating draft…'),
          progress: aiProcessProgress(generation.activeStage, generation.imageProgress)
        })
      }

      return
    }

    if (stage === 'batch-process') {
      const total = batchRun?.total ?? assignments.length

      if (batchRun && !batchRunning) {
        if (batchRun.status === 'failed') {
          onBackgroundStatusChange({
            state: 'failed',
            label: t('Batch generation failed'),
            progress: 100
          })
        } else if (batchRun.status === 'partial') {
          onBackgroundStatusChange({
            state: 'partial',
            label: t('{completed} ready · {failed} failed', {
              completed: batchCompletedCount,
              failed: batchFailedCount
            }),
            progress: 100
          })
        } else {
          onBackgroundStatusChange({
            state: 'completed',
            label: t('{count} drafts ready', { count: batchCompletedCount }),
            progress: 100
          })
        }
      } else {
        onBackgroundStatusChange({
          state: 'running',
          label: t('Generating {done}/{total} posts', {
            done: batchCompletedCount + batchFailedCount,
            total
          }),
          progress: batchPercentage
        })
      }

      return
    }

    if (stage === 'wizard' && hidden) {
      const readyCount = multiDrafts ? multiDrafts.length : 1

      onBackgroundStatusChange({
        state: 'completed',
        label: readyCount > 1 ? t('{count} drafts ready', { count: readyCount }) : t('Draft ready'),
        progress: 100
      })

      return
    }

    onBackgroundStatusChange(null)
  }, [
    stage,
    hidden,
    mode,
    generation.status,
    generation.activeStage,
    generation.imageProgress,
    batchRun,
    batchRunning,
    batchCompletedCount,
    batchFailedCount,
    batchPercentage,
    multiDrafts,
    assignments.length,
    onBackgroundStatusChange,
    t
  ])

  return (
    <>
      {stage === 'setup' && !hidden && (
        <CreateSetupDialog
          accounts={accounts}
          news={news}
          posts={instagramPosts}
          selectedAccounts={selectedAccounts}
          contentBank={contentBank}
          mode={mode}
          stance={stance}
          assignments={assignments}
          presetReference={presetReference}
          kind={kind}
          scope={scope}
          slideCount={slideCount}
          imageStyle={imageStyle ?? 'photo'}
          customInstructions={customInstructions}
          uploadedMedia={uploadedMedia}
          uploadTitle={uploadTitle}
          uploadContext={uploadContext}
          applyTemplate={applyTemplate}
          autoPublishMode={autoPublishMode}
          staggerMinutes={staggerMinutes}
          uploadingMedia={uploadingMedia}
          hasPresetReference={initialReference !== null}
          onImageStyleChange={setImageStyle}
          onCustomInstructionsChange={setCustomInstructions}
          onUploadedMediaChange={setUploadedMedia}
          onUploadTitleChange={setUploadTitle}
          onUploadContextChange={setUploadContext}
          onApplyTemplateChange={setApplyTemplate}
          onAutoPublishModeChange={setAutoPublishMode}
          onStaggerMinutesChange={setStaggerMinutes}
          onUploadingMediaChange={setUploadingMedia}
          onStanceChange={setStance}
          initialStep={setupResume}
          onToggleContentBank={() => {
            setContentBank((current) => {
              const next = !current
              if (next) {
                setSelectedAccounts([])
                setAssignments((prev) => prev.filter((item) => item.accountId === CONTENT_BANK_ACCOUNT_ID))
              } else {
                setAssignments((prev) => prev.filter((item) => item.accountId !== CONTENT_BANK_ACCOUNT_ID))
              }

              return next
            })
          }}
          onToggleAccount={(toggled) => {
            setContentBank(false)
            setAssignments((prev) => prev.filter((item) => item.accountId !== CONTENT_BANK_ACCOUNT_ID))
            setSelectedAccounts((current) => {
              const exists = current.some((entry) => entry.id === toggled.id)
              const next = exists
                ? current.filter((entry) => entry.id !== toggled.id)
                : [...current, toggled]

              if (exists) {
                setAssignments((prev) => prev.filter((item) => item.accountId !== toggled.id))
              }

              if (next.length > 1 && mode === 'manual') {
                setMode(null)
              }

              return next
            })
          }}
          onSelectAllAccounts={(all) => {
            setContentBank(false)
            setAssignments((prev) => prev.filter((item) => item.accountId !== CONTENT_BANK_ACCOUNT_ID))
            setSelectedAccounts(all)
            if (all.length > 1 && mode === 'manual') {
              setMode(null)
            }
          }}
          onClearAccounts={() => {
            setContentBank(false)
            setSelectedAccounts([])
            setAssignments([])
          }}
          onModeChange={(next) => {
            setMode(next)
            setAssignments([])
            if (initialReference !== null && (next === 'ai' || next === 'google_image')) {
              setKind('url')
            }
            setScope('all')
            setGenerated(null)
            setMultiDrafts(null)
          }}
          onSourceChange={(selected) => {
            setKind(selected)
          }}
          onSlideCountChange={setSlideCount}
          onScopeChange={(nextScope) => {
            setScope(nextScope)
          }}
          onToggleAssignment={(accountIds, reference) => {
            setAssignments((current) => {
              const existingKeys = new Set(current.map((entry) => assignmentKey(entry.accountId, entry.reference)))
              const allPresent = accountIds.every((id) => existingKeys.has(assignmentKey(id, reference)))

              if (allPresent) {
                const removeKeys = new Set(accountIds.map((id) => assignmentKey(id, reference)))

                return current.filter((entry) => !removeKeys.has(assignmentKey(entry.accountId, entry.reference)))
              }

              const next = [...current]
              for (const id of accountIds) {
                const key = assignmentKey(id, reference)
                if (!existingKeys.has(key)) {
                  next.push({ accountId: id, reference })
                }
              }

              return next
            })
            generation.reset()
          }}
          onRemoveAssignment={(accountId, reference) => {
            const target = assignmentKey(accountId, reference)
            setAssignments((current) =>
              current.filter((entry) => assignmentKey(entry.accountId, entry.reference) !== target)
            )
            generation.reset()
          }}
          onClearAssignments={() => {
            setAssignments([])
            generation.reset()
          }}
          onStart={(result: SetupResult) => {
            if (result.mode === 'upload') {
              void startBatch(result)

              return
            }

            if (result.mode === 'manual' || result.assignments.length === 0) {
              setGenerated(null)
              setMultiDrafts(null)
              setStage('wizard')

              return
            }

            if (result.assignments.length > 1) {
              void startBatch(result)

              return
            }

            setMultiDrafts(null)
            setStage('ai-process')
            void generation.start(
              result.assignments[0].reference,
              draftContentId,
              imageStyle,
              result.mode === 'google_image' ? 'google_image' : 'ai',
              {
                instructions: result.customInstructions,
                stance: result.stance === 'neutral' ? undefined : result.stance
              }
            )
          }}
          onClose={leave}
          onRefreshed={onRefresh}
        />
      )}

      {stage === 'ai-process' && (
        <Dialog
          open={!hidden}
          disablePointerDismissal
          onOpenChange={(open) => {
            if (!open) {
              if (generation.status === 'failed' || !onMinimize) {
                resumeSetup()
              } else {
                onMinimize()
              }
            }
          }}
        >
          <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
            <DialogTitle className='font-heading px-5 pt-5 text-2xl leading-8 font-semibold'>
              {t(mode === 'google_image' ? 'AI + Google Images' : 'Generate with AI')}
            </DialogTitle>
            <DialogDescription className='sr-only'>{t('Writing the draft from the chosen reference.')}</DialogDescription>
            <AiProcessView
              sourceTitle={sourceTitle}
              status={generation.status}
              activeStage={generation.activeStage}
              imageSource={mode === 'google_image' ? 'google_image' : 'ai'}
              imageProgress={generation.imageProgress}
              error={generation.error}
              onDone={() => setStage('wizard')}
              onCancel={() => {
                generation.reset()
                resumeSetup()
              }}
              onRetry={() => {
                generation.reset()
                void generation.start(
                  primaryReference,
                  draftContentId,
                  imageStyle,
                  mode === 'google_image' ? 'google_image' : 'ai',
                  {
                    instructions: customInstructions,
                    stance: stance === 'neutral' ? undefined : stance
                  }
                )
              }}
              onMinimize={onMinimize}
            />
          </DialogContent>
        </Dialog>
      )}

      {stage === 'batch-process' && (
        <Dialog
          open={!hidden}
          disablePointerDismissal
          onOpenChange={(open) => {
            if (!open) {
              if (batchRunning && onMinimize) {
                onMinimize()
              } else {
                resumeSetup()
              }
            }
          }}
        >
          <DialogContent showCloseButton={false} className='flex max-h-[calc(100dvh-2rem)] w-[640px]! max-w-[calc(100vw-2rem)]! flex-col gap-0 overflow-hidden p-0'>
            <div className='border-border flex shrink-0 items-start justify-between gap-3 border-b px-5 py-4'>
              <div className='flex min-w-0 flex-col gap-1'>
                <DialogTitle className='font-heading text-xl leading-7 font-semibold'>
                  {t('Generating {count} posts', { count: batchRun?.total ?? assignments.length })}
                </DialogTitle>
                <DialogDescription className='text-muted-foreground text-xs'>
                  {batchRun
                    ? t('{completed} completed · {failed} failed · {total} total', {
                        completed: batchCompletedCount,
                        failed: batchFailedCount,
                        total: batchRun.total
                      })
                    : t('Starting batch generation…')}
                </DialogDescription>
              </div>
              <div className='flex shrink-0 items-center gap-2'>
                {batchRun ? (
                  <Badge variant={batchRun.status === 'failed' ? 'destructive' : 'outline'}>
                    {tText(batchStatusLabel(batchRun.status))}
                  </Badge>
                ) : null}
                <Button
                  type='button'
                  variant='ghost'
                  size='icon-sm'
                  className='text-muted-foreground rounded-full'
                  aria-label={batchRunning && onMinimize ? t('Run in background') : t('Close')}
                  onClick={batchRunning && onMinimize ? onMinimize : resumeSetup}
                >
                  <XIcon aria-hidden='true' className='size-4' />
                </Button>
              </div>
            </div>

            <div className='flex min-h-0 flex-1 flex-col gap-4 p-5'>
              <div className='flex flex-col gap-1.5'>
                <div className='text-muted-foreground flex items-center justify-between text-xs'>
                  <span>
                    {autoDelivering
                      ? t('Rendering & posting {done}/{total}…', {
                          done: autoDeliverProgress?.done ?? 0,
                          total: autoDeliverProgress?.total ?? batchCompletedCount
                        })
                      : batchRunning
                        ? t('Generating drafts…')
                        : t('Finished')}
                  </span>
                  <span className='font-mono tabular-nums'>{batchPercentage}%</span>
                </div>
                <div className='bg-muted h-2 overflow-hidden rounded-full'>
                  <div
                    className='bg-primary h-full rounded-full transition-[width] duration-500'
                    style={{ width: `${batchPercentage}%` }}
                  />
                </div>
              </div>

              {batchError ? (
                <p role='alert' className='bg-destructive/10 text-destructive rounded-lg px-3 py-2 text-xs'>
                  {batchError}
                </p>
              ) : null}

              <ScrollArea className='max-h-72 min-h-0 flex-1'>
                <ul className='flex flex-col gap-2 pr-3'>
                  {(batchRun?.items ?? []).map((item) => {
                    const acct = item.account.id === null
                      ? null
                      : accounts.find((entry) => Number(entry.id) === item.account.id) ?? null

                    return (
                      <li
                        key={item.id}
                        className='border-border bg-card flex items-center gap-3 rounded-lg border px-3 py-2'
                      >
                        {item.account.id === null ? (
                          <span
                            aria-hidden='true'
                            className='bg-muted text-foreground flex size-7 shrink-0 items-center justify-center rounded-full'
                          >
                            <TrayIcon className='size-3.5' />
                          </span>
                        ) : (
                          <AccountAvatar src={acct?.profile_picture_url} className='size-7 shrink-0' />
                        )}
                        <div className='flex min-w-0 flex-1 flex-col'>
                          <span className='text-foreground truncate text-xs font-medium'>
                            {item.account.id === null ? t('Content Bank') : (item.account.handle ?? 'account')}
                            {item.reference_label ? ` · ${item.reference_label}` : ''}
                          </span>
                          {item.error ? (
                            <span className='text-destructive line-clamp-1 text-[11px]'>{item.error}</span>
                          ) : (
                            <span className={cn('text-[11px]', item.status === 'completed' ? 'text-primary' : 'text-muted-foreground')}>
                              {item.status === 'completed' ? t('Draft ready') : tText(batchStatusLabel(item.status))}
                            </span>
                          )}
                        </div>
                        {batchItemIcon(item.status)}
                      </li>
                    )
                  })}
                </ul>
              </ScrollArea>
            </div>

            <div className='border-border flex shrink-0 items-center justify-between gap-2 border-t px-5 py-3'>
              <Button type='button' variant='ghost' size='sm' onClick={resumeSetup}>
                {t('Back')}
              </Button>

              <div className='flex items-center gap-2'>
                {batchRunning && onMinimize ? (
                  <Button type='button' variant='outline' size='sm' onClick={onMinimize}>
                    {t('Run in background')}
                  </Button>
                ) : null}

                {batchRun && batchRun.failed > 0 && !batchRunning ? (
                  <Button type='button' variant='outline' size='sm' disabled={retryingBatch} onClick={() => void retryFailedBatch()}>
                    {retryingBatch ? t('Retrying…') : t('Retry failed')}
                  </Button>
                ) : null}

                {batchRun && batchRun.completed > 0 && !batchRunning && !autoDelivering ? (
                  <Button type='button' size='sm' onClick={() => openBatchInWizard(batchRun)}>
                    {t('Open {count} drafts in editor', { count: batchRun.completed })}
                  </Button>
                ) : null}
              </div>
            </div>
          </DialogContent>
        </Dialog>
      )}

      {stage === 'wizard' && (
        <Dialog open={!hidden} disablePointerDismissal onOpenChange={(open) => !open && leave()}>
          <CreateWizard
            embedded
            accounts={accounts}
            account={primaryAccount}
            multiDrafts={multiDrafts ?? undefined}
            isExistingDraft={initialDraftId !== null}
            hasUnsavedGenerated={initialDraftId === null && (multiDrafts !== null || generated !== null)}
            flowLabels={flowSteps(isAiMode)}
            flowOffset={flowSetupCount(isAiMode)}
            initialDraft={wizardDraft}
            contentId={draftContentId}
            startAt={multiDrafts ? 1 : generated ? (initialDraft ? (initialStep ?? 1) : 0) : undefined}
            templates={allTemplates(customTemplates)}
            news={news}
            onClose={leave}
            onDiscard={async () => {
              if (initialDraftId !== null) {
                return
              }

              const ids = multiDrafts
                ? multiDrafts.map((entry) => entry.contentId)
                : draftContentId !== null
                  ? [draftContentId]
                  : []

              if (ids.length === 0) {
                return
              }

              try {
                await apiRequest('DELETE', '/api/v1/contents/bulk', { ids })
                setDraftContentId(null)
                setMultiDrafts(null)
                setGenerated(null)
                onRefresh()
              } catch {
                // Best-effort cleanup so the operator is never trapped in the dialog.
              }
            }}
            onBack={resumeSetup}
            onSave={async (draft, submission: WizardSubmission) => {
              try {
                const bareHandle = draft.accountName.trim().replace(/^@/, '').toLowerCase()
                const resolvedAccount = bareHandle === ''
                  ? null
                  : (accounts.find((entry) => entry.handle.replace(/^@/, '').toLowerCase() === bareHandle) ?? primaryAccount)
                const contentId = await persistDraft(draft, resolvedAccount, draftContentId)

                if (submission.action === 'publish') {
                  await apiRequest('POST', '/api/v1/contents/publish', { ids: [contentId] })
                  toast.success(t('Publication queued.'))
                } else if (submission.action === 'schedule' && submission.scheduledAt) {
                  await apiRequest('POST', `/api/v1/contents/${contentId}/schedule`, {
                    scheduled_at: new Date(submission.scheduledAt).toISOString()
                  })
                  toast.success(t('Post scheduled.'))
                } else {
                  toast.success(t('Draft saved.'))
                }

                onSaved(contentId)
              } catch (caught) {
                toast.error(caught instanceof Error ? caught.message : t('The draft could not be saved.'))
              }
            }}
            onSaveAll={async (items: MultiDraftSaveItem[], submission: WizardSubmission) => {
              try {
                const savedIds: number[] = []

                for (const item of items) {
                  const bareHandle = item.draft.accountName.trim().replace(/^@/, '').toLowerCase()
                  const resolvedAccount = bareHandle === ''
                    ? null
                    : (accounts.find((entry) => entry.handle.replace(/^@/, '').toLowerCase() === bareHandle) ?? item.account)
                  const id = await persistDraft(item.draft, resolvedAccount, item.contentId)
                  savedIds.push(id)

                  if (submission.action === 'schedule') {
                    const scheduled = item.draft.schedule.enabled && item.draft.schedule.date && item.draft.schedule.time
                      ? `${item.draft.schedule.date}T${item.draft.schedule.time}`
                      : submission.scheduledAt

                    if (scheduled) {
                      await apiRequest('POST', `/api/v1/contents/${id}/schedule`, {
                        scheduled_at: new Date(scheduled).toISOString()
                      })
                    }
                  }
                }

                if (submission.action === 'publish' && savedIds.length > 0) {
                  await apiRequest('POST', '/api/v1/contents/publish', { ids: savedIds })
                  toast.success(t('{count} publications queued.', { count: savedIds.length }))
                } else if (submission.action === 'schedule') {
                  toast.success(t('{count} posts scheduled.', { count: savedIds.length }))
                } else {
                  toast.success(t('{count} drafts saved.', { count: savedIds.length }))
                }

                if (savedIds[0] !== undefined) {
                  onSaved(savedIds[0])
                } else {
                  onClose()
                }
              } catch (caught) {
                toast.error(caught instanceof Error ? caught.message : t('The drafts could not be saved.'))
              }
            }}
          />
        </Dialog>
      )}
    </>
  )
}

export default CreateFlow

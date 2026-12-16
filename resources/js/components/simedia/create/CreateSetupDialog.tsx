import { useEffect, useState } from 'react'

import { router } from '@inertiajs/react'
import { ArrowLeftIcon, ArrowRightIcon, XIcon } from '@phosphor-icons/react'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreatePickDialog, {
  CONTENT_BANK_ACCOUNT_ID,
  MAX_BATCH_POSTS,
  type ArticleScopeFilter,
  type DraftAssignment
} from '@/components/simedia/create/CreatePickDialog'
import CreateUploadStep, {
  type AutoPublishMode,
  type UploadedBatchMedia
} from '@/components/simedia/create/CreateUploadStep'
import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { flowSetupCount, flowSteps } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { InstagramAccount, InstagramPost, NewsItem } from '@/types/narvia-types'
import type { ReferenceKind, WizardReference } from '@/types/wizard'

export type SetupStep = 'account' | 'how' | 'reference'
export type CreateStance = 'neutral' | 'pro' | 'contra'

export type SetupResult = {
  accounts: InstagramAccount[]
  contentBank: boolean
  mode: CreateMode
  stance: CreateStance
  kind: ReferenceKind | null
  slideCount: number
  scope: ArticleScopeFilter
  assignments: DraftAssignment[]
  imageStyle: string
  customInstructions: string
  uploadedMedia?: UploadedBatchMedia[]
  uploadTitle?: string
  uploadContext?: string
  applyTemplate?: boolean
  autoPublishMode?: AutoPublishMode
  staggerMinutes?: number
}

const STANCES: { value: CreateStance; label: string }[] = [
  { value: 'neutral', label: 'Neutral' },
  { value: 'pro', label: 'Pro' },
  { value: 'contra', label: 'Contra' }
]

const STEP_ORDER: SetupStep[] = ['account', 'how', 'reference']

const STEP_COPY: Record<SetupStep, { title: string; description: string }> = {
  account: {
    title: 'Choose accounts',
    description: 'Select one account for a single post, or multiple accounts to create in batch.'
  },
  how: {
    title: 'How will this post be made?',
    description: 'Write it yourself, or let AI draft it from one or more references.'
  },
  reference: {
    title: 'Choose references',
    description: 'Pick one or more articles, Instagram posts, or links (up to 20 posts total).'
  }
}

/** A manual draft never needs a source or a reference, so its path is two questions long. */
const manualSteps: SetupStep[] = ['account', 'how']

/**
 * Everything a draft needs before it is written, one question per screen.
 *
 * The four entry decisions that used to be four dialogs are now four steps with one question on
 * screen at a time: the operator always knows what is being asked, what is answered, and how much is
 * left. The step indicator is the wizard's own, so the setup and the wizard read as one flow.
 *
 * Manual work shortens the path to two steps in place: choosing it visibly removes the source and
 * reference questions instead of silently skipping them.
 */
export const CreateSetupDialog = ({
  accounts,
  news,
  posts,
  selectedAccounts,
  contentBank,
  mode,
  stance,
  assignments,
  presetReference = null,
  kind,
  scope,
  slideCount,
  imageStyle,
  customInstructions,
  uploadedMedia = [],
  uploadTitle = '',
  uploadContext = '',
  applyTemplate = false,
  autoPublishMode = 'review',
  staggerMinutes = 10,
  uploadingMedia = false,
  hasPresetReference = false,
  initialStep,
  onToggleAccount,
  onToggleContentBank,
  onSelectAllAccounts,
  onClearAccounts,
  onModeChange,
  onStanceChange,
  onSourceChange,
  onSlideCountChange,
  onImageStyleChange,
  onCustomInstructionsChange,
  onUploadedMediaChange,
  onUploadTitleChange,
  onUploadContextChange,
  onApplyTemplateChange,
  onAutoPublishModeChange,
  onStaggerMinutesChange,
  onUploadingMediaChange,
  onToggleAssignment,
  onRemoveAssignment,
  onClearAssignments,
  onScopeChange,
  onStart,
  onClose,
  onRefreshed
}: {
  accounts: InstagramAccount[]
  news: NewsItem[]
  posts: InstagramPost[]
  selectedAccounts: InstagramAccount[]
  contentBank: boolean
  mode: CreateMode | null
  stance: CreateStance
  assignments: DraftAssignment[]
  presetReference?: WizardReference
  kind: ReferenceKind | null
  scope: ArticleScopeFilter
  slideCount: number
  imageStyle: string
  customInstructions: string
  uploadedMedia?: UploadedBatchMedia[]
  uploadTitle?: string
  uploadContext?: string
  applyTemplate?: boolean
  autoPublishMode?: AutoPublishMode
  staggerMinutes?: number
  uploadingMedia?: boolean
  /** True when opened from Search with a reference already chosen, skipping the reference step. */
  hasPresetReference?: boolean
  /** The setup question to reopen when the wizard steps back; defaults to the first. */
  initialStep?: SetupStep
  onToggleAccount: (account: InstagramAccount) => void
  onToggleContentBank: () => void
  onSelectAllAccounts: (accounts: InstagramAccount[]) => void
  onClearAccounts: () => void
  onModeChange: (mode: CreateMode) => void
  onStanceChange: (stance: CreateStance) => void
  onSourceChange: (kind: ReferenceKind) => void
  onSlideCountChange: (count: number) => void
  onImageStyleChange: (value: string) => void
  onCustomInstructionsChange: (value: string) => void
  onUploadedMediaChange?: (next: UploadedBatchMedia[]) => void
  onUploadTitleChange?: (value: string) => void
  onUploadContextChange?: (value: string) => void
  onApplyTemplateChange?: (value: boolean) => void
  onAutoPublishModeChange?: (value: AutoPublishMode) => void
  onStaggerMinutesChange?: (value: number) => void
  onUploadingMediaChange?: (busy: boolean) => void
  onToggleAssignment: (accountIds: string[], reference: NonNullable<WizardReference>) => void
  onRemoveAssignment: (accountId: string, reference: NonNullable<WizardReference>) => void
  onClearAssignments: () => void
  onScopeChange: (scope: ArticleScopeFilter) => void
  onStart: (result: SetupResult) => void
  onClose: () => void
  onRefreshed?: () => void
}) => {
  const { t, tText } = useLocale()
  const [step, setStep] = useState<SetupStep>(initialStep ?? 'account')

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Escape' || event.defaultPrevented) {
        return
      }

      if (document.querySelector('[data-slot="popover-content"], [data-slot="dropdown-menu-content"]') !== null) {
        return
      }

      event.preventDefault()
      onClose()
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [onClose])

  // Until a mode is chosen the indicator shows the longest path, so the operator sees every
  // question the flow can ask; picking Manual visibly removes the two it will not.
  const aiPath = mode !== 'manual' && !hasPresetReference
  const steps = mode === 'manual' || hasPresetReference ? manualSteps : STEP_ORDER
  const index = Math.max(0, steps.indexOf(step))
  const current = steps[index] ?? 'account'
  const isLast = index === steps.length - 1
  const effectiveAssignments: DraftAssignment[] =
    hasPresetReference && presetReference
      ? contentBank
        ? [{ accountId: CONTENT_BANK_ACCOUNT_ID, reference: presetReference }]
        : selectedAccounts.map((account) => ({ accountId: account.id, reference: presetReference }))
      : assignments
  const isUploadMode = mode === 'upload'
  const uploadTargetCount = contentBank ? 1 : selectedAccounts.length
  const totalPosts = isUploadMode ? uploadTargetCount : effectiveAssignments.length
  const overLimit = totalPosts > MAX_BATCH_POSTS

  // The two labels the setup owns, followed by the wizard's three: one journey, not two steppers.
  const flow = flowSteps(aiPath)

  const complete = flow.map((label, position) => {
    if (position >= flowSetupCount(aiPath)) {
      return false
    }

    const entry = steps[position]

    if (entry === 'account') {
      return contentBank || (selectedAccounts.length > 0 && selectedAccounts.length <= MAX_BATCH_POSTS)
    }

    if (entry === 'how') {
      return mode !== null && !(selectedAccounts.length > 1 && mode === 'manual')
    }

    if (isUploadMode) {
      return uploadedMedia.length >= 1 && uploadedMedia.length <= 5 && uploadContext.trim().length > 0 && !uploadingMedia && !overLimit
    }

    return effectiveAssignments.length > 0 && !overLimit
  })

  const canAdvance = complete[index] ?? false

  const next = () => {
    if (!canAdvance) {
      return
    }

    if (isLast) {
      finish()

      return
    }

    setStep(steps[index + 1] as SetupStep)
  }

  const back = () => {
    if (index === 0) {
      onClose()

      return
    }

    setStep(steps[index - 1] as SetupStep)
  }

  const finish = (overrideAssignments?: DraftAssignment[]) => {
    if ((!contentBank && selectedAccounts.length === 0) || mode === null) {
      return
    }

    onStart({
      accounts: selectedAccounts,
      contentBank,
      mode,
      stance: hasPresetReference || isUploadMode ? stance : 'neutral',
      kind,
      slideCount: isUploadMode ? Math.max(1, uploadedMedia.length) : slideCount,
      scope,
      assignments: overrideAssignments ?? effectiveAssignments,
      imageStyle,
      customInstructions: hasPresetReference || isUploadMode ? customInstructions : '',
      ...(isUploadMode
        ? {
            uploadedMedia,
            uploadTitle,
            uploadContext,
            applyTemplate,
            autoPublishMode: contentBank ? 'review' : autoPublishMode,
            staggerMinutes
          }
        : {})
    })
  }

  const startLabel = isLast
    ? isUploadMode
      ? !contentBank && autoPublishMode === 'publish'
        ? t('Generate & publish ({count})', { count: totalPosts })
        : !contentBank && autoPublishMode === 'stagger'
          ? t('Generate & schedule ({count})', { count: totalPosts })
          : totalPosts > 1
            ? t('Generate {count} posts', { count: totalPosts })
            : t('Generate post')
      : totalPosts > 1
        ? t('Generate {count} posts', { count: totalPosts })
        : t('Start')
    : t('Next')

  const copy =
    current === 'reference' && isUploadMode
      ? {
          title: 'Upload media & context',
          description: 'Upload your photo, carousel, or video and describe the context. AI will write varied copy for every selected account.'
        }
      : STEP_COPY[current]

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      {/* The phone header owns the close button, so the primitive's own X would sit on top of
          Next. */}
      <DialogContent
        showCloseButton={false}
        className={cn(
          // A phone gets a compact card, not a full screen: these steps hold two or three choices,
          // and stretching them to the viewport left most of it empty. Reference is the exception —
          // its two-column grid really does fill the screen.
          'max-w-[calc(100vw-2rem)]! max-h-[calc(100dvh-2rem)] gap-0 overflow-hidden p-0 max-md:flex! max-md:flex-col!',
          // Reference is judged from its pictures, so on desktop it matches the wizard's Detail
          // step rather than the setup's own width.
          current === 'reference' ? 'flex! w-[64rem]! flex-col! md:h-[min(56rem,calc(100dvh-2rem))]! overflow-hidden!' : 'w-[510px]!',
          // The account list is the only step that grows with data. A stable frame keeps the footer
          // in place; the list scrolls inside it once there are more rows than fit.
          current === 'account' && 'md:h-[540px]!',
          current === 'reference' &&
            'max-md:h-dvh! max-md:max-h-dvh! max-md:w-full! max-md:max-w-none! max-md:rounded-none! max-md:p-0!'
        )}
      >        {/* Phone header: the step names itself on the left, its action on the right, and a thin bar
            carries the progress. The desktop header keeps the stepper and the footer. */}
        <header className='border-border flex h-14 shrink-0 items-center gap-2 border-b px-2 md:hidden'>
          {/* Prev only exists once there is somewhere to go back to. A disabled arrow on the first
              step offered a control that could not act; the spacer keeps the title from shifting
              sideways when the arrow appears on the next step. */}
          {index > 0 ? (
            <Button
              type='button'
              variant='ghost'
              size='icon'
              className='size-10 shrink-0 rounded-full'
              aria-label={t('Previous step')}
              onClick={back}
            >
              <ArrowLeftIcon aria-hidden='true' className='size-5' />
            </Button>
          ) : (
            <span aria-hidden='true' className='size-10 shrink-0' />
          )}

          <span className='text-foreground min-w-0 flex-1 truncate text-center text-base leading-5 font-semibold'>
            {flow[index]}
          </span>

          <Button
            type='button'
            variant='ghost'
            size='icon'
            className='text-muted-foreground size-10 shrink-0 rounded-full'
            aria-label={t('Close')}
            onClick={onClose}
          >
            <XIcon aria-hidden='true' className='size-5' />
          </Button>

          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='text-primary h-10 shrink-0 px-2 text-sm font-semibold'
            disabled={!canAdvance}
            onClick={next}
          >
            {startLabel}
          </Button>
        </header>

        <div className='bg-border h-0.5 shrink-0 md:hidden' aria-hidden='true'>
          <div
            className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
            style={{ width: `${flow.length > 1 ? ((index + 1) / flow.length) * 100 : 0}%` }}
          />
        </div>

        <div className='flex shrink-0 flex-col gap-3 px-5 pt-5 pb-4 max-md:hidden'>
          <div className='flex items-start gap-3'>
            <div className='flex min-w-0 flex-1 flex-col gap-1'>
              {/* One title for the dialog: the phone header names the step visually, this keeps the
                  accessible name even when that header is hidden. */}
              <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>{tText(copy.title)}</DialogTitle>
              <DialogDescription className='text-muted-foreground text-sm'>{tText(copy.description)}</DialogDescription>
            </div>

            <Button
              type='button'
              variant='ghost'
              size='icon-sm'
              className='text-muted-foreground shrink-0 rounded-full'
              aria-label={t('Close')}
              onClick={onClose}
            >
              <XIcon aria-hidden='true' className='size-4' />
            </Button>
          </div>

          {/* The same thin progress bar the phone header carries, instead of the numbered
              pipeline: the title above already names the step, so seven dots only added noise. */}
          <div className='bg-border h-0.5 overflow-hidden rounded-full' aria-hidden='true'>
            <div
              className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
              style={{ width: `${flow.length > 1 ? ((index + 1) / flow.length) * 100 : 0}%` }}
            />
          </div>
        </div>

        <div className='border-border flex min-h-0 min-w-0 flex-1 flex-col border-t max-md:overflow-y-auto'>
          {current === 'account' && (
            <CreateAccountDialog
              accounts={accounts}
              selectedIds={selectedAccounts.map((entry) => entry.id)}
              contentBank={contentBank}
              onToggle={onToggleAccount}
              onToggleContentBank={onToggleContentBank}
              onSelectAll={onSelectAllAccounts}
              onClear={onClearAccounts}
              onGoToAccounts={() => {
                onClose()
                router.visit('/simedia/accounts')
              }}
            />
          )}

          {current === 'how' && (
            <div className='flex flex-col overflow-y-auto'>
              <CreateModeDialog
                selected={mode}
                multiAccount={selectedAccounts.length > 1}
                hideManual={hasPresetReference}
                onSelect={onModeChange}
              />

              {hasPresetReference && (mode === 'ai' || mode === 'google_image') ? (
                <div className='border-border flex flex-col gap-3.5 border-t px-5 py-4'>
                  <div className='flex flex-col gap-1.5'>
                    <span className='text-muted-foreground text-xs font-medium'>{t('Angle / Stance')}</span>
                    <div role='group' aria-label={t('Angle / Stance')} className='grid grid-cols-3 gap-1.5'>
                      {STANCES.map((option) => {
                        const active = stance === option.value

                        return (
                          <button
                            key={option.value}
                            type='button'
                            aria-pressed={active}
                            onClick={() => onStanceChange(option.value)}
                            className={cn(
                              'h-8 rounded-lg border text-xs font-medium transition-colors',
                              active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            )}
                          >
                            {tText(option.label)}
                          </button>
                        )
                      })}
                    </div>
                  </div>

                  <label htmlFor='create-custom-prompt' className='flex flex-col gap-1.5'>
                    <span className='text-muted-foreground text-xs font-medium'>{t('Custom prompt (optional)')}</span>
                    <Textarea
                      id='create-custom-prompt'
                      value={customInstructions}
                      onChange={(event) => onCustomInstructionsChange(event.target.value)}
                      maxLength={1000}
                      rows={2}
                      placeholder={t('Optional instructions for AI (tone, angle, focus)…')}
                      className='min-h-0 resize-none text-xs'
                    />
                  </label>

                  {hasPresetReference && presetReference?.kind === 'url' ? (
                    <>
                      <div className='bg-muted/60 flex flex-col gap-0.5 rounded-lg px-3 py-2 text-xs'>
                        <span className='text-muted-foreground font-medium'>{presetReference.scraped.source}</span>
                        <span className='line-clamp-1 font-medium'>{presetReference.scraped.title}</span>
                      </div>

                      <div className='flex flex-wrap items-center justify-between gap-3'>
                        <label htmlFor='preset-reference-slides' className='flex items-center gap-2 text-sm'>
                          <span className='text-muted-foreground text-xs font-medium'>{t('Slides')}</span>
                          <Input
                            id='preset-reference-slides'
                            type='number'
                            inputMode='numeric'
                            min={1}
                            max={MAX_SLIDES}
                            step={1}
                            value={slideCount > 0 ? String(slideCount) : ''}
                            onChange={(event) => onSlideCountChange(Number(clampSlideCount(event.target.value)))}
                            className='h-8 w-16 text-center tabular-nums'
                          />
                        </label>

                        {mode === 'ai' ? (
                          <ImageStylePopover value={imageStyle} onChange={onImageStyleChange} align='end' />
                        ) : null}
                      </div>
                    </>
                  ) : null}
                </div>
              ) : null}
            </div>
          )}

          {/* The reference step is only reachable after a source was picked, so `kind` is set here
              even though the page holds it as nullable until then. */}
          {current === 'reference' && isUploadMode ? (
            <CreateUploadStep
              media={uploadedMedia}
              title={uploadTitle}
              context={uploadContext}
              stance={stance}
              customInstructions={customInstructions}
              applyTemplate={applyTemplate}
              autoPublishMode={autoPublishMode}
              staggerMinutes={staggerMinutes}
              accountCount={selectedAccounts.length}
              contentBank={contentBank}
              uploading={uploadingMedia}
              onMediaChange={(next) => onUploadedMediaChange?.(next)}
              onTitleChange={(value) => onUploadTitleChange?.(value)}
              onContextChange={(value) => onUploadContextChange?.(value)}
              onStanceChange={onStanceChange}
              onCustomInstructionsChange={onCustomInstructionsChange}
              onApplyTemplateChange={(value) => onApplyTemplateChange?.(value)}
              onAutoPublishModeChange={(value) => onAutoPublishModeChange?.(value)}
              onStaggerMinutesChange={(value) => onStaggerMinutesChange?.(value)}
              onUploadingChange={(busy) => onUploadingMediaChange?.(busy)}
            />
          ) : current === 'reference' ? (
            <>
              <CreatePickDialog
                kind={kind}
                scope={scope}
                selectedAccounts={selectedAccounts}
                contentBank={contentBank}
                news={news}
                posts={posts}
                assignments={assignments}
                slideCount={slideCount}
                imageStyle={imageStyle}
                showImageStyle={mode === 'ai'}
                onSlideCountChange={onSlideCountChange}
                onImageStyleChange={onImageStyleChange}
                onKindChange={onSourceChange}
                onToggleAssignment={onToggleAssignment}
                onRemoveAssignment={onRemoveAssignment}
                onClearAssignments={onClearAssignments}
                onScopeChange={onScopeChange}
                onRefreshed={onRefreshed}
              />

              {selectedAccounts.length === 1 || contentBank ? (
                <div className='border-border shrink-0 border-t px-4 py-2 md:hidden'>
                  <Button
                    type='button'
                    variant='ghost'
                    size='sm'
                    className='h-9 w-full px-2 text-sm'
                    onClick={() => {
                      onClearAssignments()
                      finish([])
                    }}
                  >
                    {t('Start from scratch')}
                  </Button>
                </div>
              ) : null}
            </>
          ) : null}
        </div>

        <div className='border-border flex shrink-0 items-center justify-between border-t px-5 py-3 max-md:hidden'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={back}>
            {index === 0 ? t('Cancel') : t('Back')}
          </Button>

          <div className='flex items-center gap-2'>
            {current === 'reference' && !isUploadMode && (selectedAccounts.length === 1 || contentBank) && (
              <Button
                type='button'
                variant='ghost'
                size='sm'
                className='h-8 px-2 text-sm'
                onClick={() => {
                  onClearAssignments()
                  finish([])
                }}
              >
                {t('Start from scratch')}
              </Button>
            )}

            <Button
              type='button'
              size='sm'
              className='h-8 gap-1.5 px-3 text-sm font-semibold'
              disabled={!canAdvance}
              onClick={next}
            >
              {startLabel}
              <ArrowRightIcon aria-hidden='true' className='size-4' />
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateSetupDialog

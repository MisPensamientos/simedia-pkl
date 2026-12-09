import { useEffect, useRef, useState } from 'react'

import { CheckCircleIcon, TrayIcon } from '@phosphor-icons/react'

import CarouselArrow from '@/components/simedia/CarouselArrow'
import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { VideoPlayToggle } from '@/components/simedia/VideoPlayToggle'
import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import { useLocale } from '@/components/LocaleProvider'
import type { TranslationKey, TranslationParams } from '@/lib/i18n'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Separator } from '@/components/ui/separator'
import { Switch } from '@/components/ui/switch'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { DEFAULT_COVER_CATEGORY, canvasContainClass, carouselSlideCount, displayAccountHandle, isSlideShowSource, isSlideTemplateEnabled, slideHiddenSlots, slideNewsSource, slidesFor, todayIsoDate } from '@/lib/wizard'
import { formatSourceBadge } from '@/lib/photo-credit'
import { cn } from '@/lib/utils'
import type { InstagramAccount, NarviaTemplate } from '@/types/narvia-types'
import type { WizardDraft, WizardSchedule } from '@/types/wizard'

const slideLabel = (draft: WizardDraft, index: number, total: number, t: (key: TranslationKey, params?: TranslationParams) => string): string => {
  if (draft.format === 'Single Image') {
    return t('Image')
  }

  if (index === 0) {
    return t('Cover')
  }

  if (index === total - 1) {
    return t('Closing')
  }

  return t('Slide {number}', { number: index + 1 })
}

const DetailRow = ({ label, value }: { label: string; value: string }) => (
  <div className='flex min-w-0 flex-col gap-0.5'>
    <span className='text-muted-foreground text-xs'>{label}</span>
    <span className='text-foreground truncate text-sm'>{value}</span>
  </div>
)

/**
 * Publication step.
 *
 * The canvas fills its column with no padding and carries its own slide arrows, the same way the
 * Detail step does. The facts sit in the narrow column beside it — account, format, ratio, slides,
 * template, news source — stated as label/value pairs rather than cards. That column scrolls with
 * its scrollbar hidden, because the panel height is fixed.
 */
export const PublicationStep = ({
  draft,
  template,
  news,
  accounts,
  schedule,
  onScheduleChange,
  onAccountChange,
  publishDisabled = false,
  onPublishNow
}: {
  draft: WizardDraft
  template: NarviaTemplate | null
  news: { title: string; source: string } | null
  accounts: InstagramAccount[]
  schedule: WizardSchedule
  onScheduleChange: (schedule: WizardSchedule) => void
  /** Assigns a target account, or clears it back to Content Bank (`null`). */
  onAccountChange?: (account: InstagramAccount | null) => void
  /** A schedule needs both a date and a time, which the top bar cannot see. */
  publishDisabled?: boolean
  onPublishNow: () => void
}) => {
  const { t } = useLocale()
  const [activeSlide, setActiveSlide] = useState(0)
  const previewVideo = useRef<HTMLVideoElement>(null)
  const viewportEl = useRef<HTMLDivElement>(null)
  const [videoPlaying, setVideoPlaying] = useState(false)

  const accountLabel = draft.accountName ? displayAccountHandle(draft.accountName) : ''
  const total = carouselSlideCount(draft)
  // Publication can open a draft whose slide copy is shorter than its media array. Pad the rows so
  // every tab has a mounted child; otherwise the track translates onto an empty slot.
  const slides = slidesFor(total, draft.slides)
  const safeIndex = Math.min(activeSlide, slides.length - 1)
  const swipe = useSlideSwipe({ count: total, index: safeIndex, onChange: setActiveSlide, keyboard: true })
  const activeMedia = draft.media[safeIndex] ?? null

  useEffect(() => {
    viewportEl.current?.querySelectorAll('video').forEach((video) => video.pause())
    setVideoPlaying(false)
  }, [safeIndex])

  // The chosen account has to be able to publish, not merely be connected: a seeded account has no
  // provider reference, so an immediate publish or a schedule would both be refused by the server.
  // Being connected locally is the wrong question, and it is the one that let the button be pressed.
  // `accountLabel` carries the `@` the canvas draws; `handle` is stored bare, so both are compared
  // bare. Comparing them as written never matched, which disabled the button for every account.
  const bareHandle = (value: string): string => value.replace(/^@/, '').toLowerCase()

  const chosen = accountLabel !== ''
    ? accounts.find((account) => bareHandle(account.handle) === bareHandle(accountLabel))
    : undefined

  const connected = chosen?.connected ?? false
  const canPublish = chosen?.capabilities.publication ?? false

  return (
    <div className='flex h-full min-h-0 flex-col gap-3 md:flex-row md:gap-4'>
      <div
        ref={(element) => {
          viewportEl.current = element
          swipe.viewportRef(element)
        }}
        // A phone gets a thumbnail, not a canvas: 180px leaves room for the facts under it, the way
        // Instagram's own compose screen does. Desktop keeps the full-height canvas.
        className={`bg-background relative flex h-[180px] min-h-0 max-h-[180px] shrink-0 items-center justify-center overflow-hidden md:h-full md:max-h-none md:min-w-0 md:flex-1 ${swipe.cursorClass}`}
        onTouchStart={swipe.onTouchStart}
        onTouchEnd={swipe.onTouchEnd}
        onPointerDown={swipe.onPointerDown}
        onPointerMove={swipe.onPointerMove}
        onPointerUp={swipe.onPointerUp}
        onPointerCancel={swipe.onPointerCancel}
        onClickCapture={swipe.onClickCapture}
      >
        <SlideTrack index={safeIndex} dragOffset={swipe.dragOffset} dragging={swipe.dragging}>
          {Array.from({ length: total }, (_, slideIndex) => {
            const cover = slideIndex === 0
            const closing = draft.format === 'Carousel' && slideIndex === total - 1
            const row = slides[slideIndex] ?? null
            const media = draft.media[slideIndex]
            const playingSlide = slideIndex === safeIndex

            return (
              <div key={slides[slideIndex]?.id ?? slideIndex} className='flex size-full items-center justify-center [container-type:size]'>
                <TemplateSlide
                  aspect={draft.aspect}
                  className={canvasContainClass(draft.aspect)}
                layout={template?.layout}
                customConfig={template?.customConfig ?? null}
                slideIndex={slideIndex}
                slideCount={total}
                showCategory={draft.showCategory !== false}
                hiddenSlots={slideHiddenSlots(row)}
                showSource={isSlideShowSource(draft, slideIndex)}
                newsSource={slideNewsSource(draft, slideIndex, news?.source ?? (draft.newsSource.trim() || null))}
                accent={template?.accent}
                tagBackground={template?.tagBackground}
                footerBackground={template?.footerBackground}
                backdrop={
                  draft.media[slideIndex]?.kind === 'video'
                    ? draft.media[slideIndex]?.coverUrl
                      ? undefined
                      : template?.backdrop
                    : draft.media[slideIndex]?.url
                      ? undefined
                      : template?.backdrop
                }
                imageUrl={
                  draft.media[slideIndex]?.kind === 'video'
                    ? (draft.media[slideIndex]?.coverUrl ?? null)
                    : (draft.media[slideIndex]?.url ?? null)
                }
                framing={
                  draft.media[slideIndex]?.framing ??
                  row?.framing ?? { fit: 'cover', x: 50, y: 50, zoom: 1 }
                }
                videoUrl={playingSlide && media?.kind === 'video' ? media.url : undefined}
                videoPoster={media?.kind === 'video' ? (media.coverUrl ?? null) : null}
                videoKeepAudio={media?.keepAudio !== false}
                videoClipStart={media?.clipStart}
                videoClipEnd={media?.clipEnd}
                videoRef={playingSlide && media?.kind === 'video' ? previewVideo : undefined}
                onVideoPlayingChange={playingSlide && media?.kind === 'video' ? setVideoPlaying : undefined}
                category={(draft.category ?? '').trim() || DEFAULT_COVER_CATEGORY}
                headline={cover || closing ? draft.headline : (row?.headline ?? '')}
                opening={cover ? draft.opening : (row?.body ?? '')}
                handle={accountLabel}
                textStyle={draft.textStyle}
                role={closing ? 'cta' : cover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content'}
                templateEnabled={isSlideTemplateEnabled(row)}
              />
              </div>
            )
          })}
        </SlideTrack>

        {activeMedia?.kind === 'video' ? (
          <VideoPlayToggle
            playing={videoPlaying}
            onToggle={() => {
              if (previewVideo.current?.paused) {
                void previewVideo.current.play()
              } else {
                previewVideo.current?.pause()
              }
            }}
          />
        ) : null}

        {total > 1 && (
          <>
            <CarouselArrow
              direction='left'
              label={t('Previous slide')}
              variant='compact'
              disabled={safeIndex === 0}
              onClick={() => setActiveSlide(safeIndex - 1)}
            />

            <CarouselArrow
              direction='right'
              label={t('Next slide')}
              variant='compact'
              disabled={safeIndex >= total - 1}
              onClick={() => setActiveSlide(safeIndex + 1)}
            />

            <span
              aria-live='polite'
              aria-atomic='true'
              className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-20 flex -translate-x-1/2 items-center rounded-full px-2 py-1.5'
            >
              <span className='sr-only'>
                Slide {safeIndex + 1} of {total}
              </span>
              <SlideDots count={total} index={safeIndex} onSelect={setActiveSlide} className='px-0.5' />
            </span>
          </>
        )}
      </div>

      <div className='no-scrollbar flex min-h-0 w-full min-w-0 flex-1 flex-col gap-3 overflow-y-auto md:flex-none md:w-[19.5rem] lg:w-[24rem]'>
        {onAccountChange ? (
          <div className='flex flex-col gap-1.5'>
            <Label htmlFor='publication-target-account' className='text-muted-foreground text-xs font-normal'>
              {t('Target account')}
            </Label>
            <Select
              value={chosen ? String(chosen.id) : '__content_bank__'}
              onValueChange={(value) => {
                if (!value || value === '__content_bank__') {
                  onAccountChange(null)

                  return
                }

                const picked = accounts.find((entry) => String(entry.id) === value) ?? null
                onAccountChange(picked)
              }}
            >
              <SelectTrigger id='publication-target-account' size='sm' className='w-full text-xs'>
                <SelectValue>
                  {chosen ? (
                    <span className='flex items-center gap-1.5 truncate'>
                      {chosen.connected ? (
                        <CheckCircleIcon aria-hidden='true' className='text-primary size-3.5 shrink-0' weight='fill' />
                      ) : null}
                      <span className='truncate'>{displayAccountHandle(chosen.handle)}</span>
                    </span>
                  ) : (
                    <span className='flex items-center gap-1.5 truncate'>
                      <TrayIcon aria-hidden='true' className='text-muted-foreground size-3.5 shrink-0' />
                      <span className='truncate'>{t('Content Bank (No account)')}</span>
                    </span>
                  )}
                </SelectValue>
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='__content_bank__'>{t('Content Bank (No account)')}</SelectItem>
                {accounts.map((entry) => (
                  <SelectItem key={entry.id} value={String(entry.id)}>
                    {displayAccountHandle(entry.handle)}
                    {entry.location ? ` · ${entry.location}` : ''}
                    {!entry.connected ? ` (${t('Disconnected')})` : ''}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        ) : (
          <div className='flex items-center gap-2'>
            {chosen ? (
              <>
                {connected ? (
                  <CheckCircleIcon aria-hidden='true' className='text-primary size-4 shrink-0' weight='fill' />
                ) : null}
                <span className='truncate text-sm font-medium'>{accountLabel}</span>
                <span className='text-muted-foreground shrink-0 text-xs'>
                  {connected ? t('Connected') : t('Not connected')}
                </span>
              </>
            ) : (
              <>
                <TrayIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />
                <span className='truncate text-sm font-medium'>{t('Content Bank (No account)')}</span>
              </>
            )}
          </div>
        )}

        <Separator />

        <div className='grid grid-cols-2 gap-3'>
          <DetailRow label={t('Format')} value={draft.format === 'Single Image' ? t('Single image') : t('Carousel')} />
          <DetailRow label={t('Ratio')} value={draft.aspect} />
          <DetailRow label={t('Slides')} value={String(total)} />
          <DetailRow label={t('Template')} value={template?.name ?? t('Default')} />
        </div>

        <Separator />

        <DetailRow
          label={t('News source')}
          value={
            news
              ? `${news.source} — ${news.title}`
              : draft.newsSource.trim() !== ''
                ? formatSourceBadge(draft.newsSource)
                : t('No news source (manual)')
          }
        />

        <div className='flex flex-col gap-1'>
          <span className='text-muted-foreground text-xs'>{t('Slides in this post')}</span>
          <div className='flex flex-wrap gap-1'>
            {Array.from({ length: total }, (_, index) => (
              <span
                key={index}
                className={cn(
                  'rounded-md border px-2 py-0.5 text-xs',
                  index === safeIndex ? 'border-primary text-foreground' : 'border-border text-muted-foreground'
                )}
              >
                {slideLabel(draft, index, total, t)}
              </span>
            ))}
          </div>
        </div>

        <Separator />

        <div className='flex flex-col gap-3'>
          <div className='flex items-center justify-between gap-3'>
            <Label htmlFor='publication-schedule' className='text-sm font-medium'>
              Schedule content
            </Label>
            <Switch
              id='publication-schedule'
              checked={schedule.enabled}
              disabled={!canPublish}
              onCheckedChange={(enabled) => onScheduleChange({ ...schedule, enabled })}
              aria-controls={schedule.enabled ? 'publication-schedule-fields' : undefined}
            />
          </div>

          {/* One terminal action per state: the switch chooses between an immediate publish and
              a scheduled one, so the two never compete for the same click. */}
          {schedule.enabled ? (
            <div id='publication-schedule-fields' className='flex flex-col gap-3'>
              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='publication-schedule-date' className='text-muted-foreground text-xs font-normal'>
                  {t('Date')}
                </Label>
                <Input
                  id='publication-schedule-date'
                  type='date'
                  min={todayIsoDate()}
                  value={schedule.date}
                  onChange={(event) => onScheduleChange({ ...schedule, date: event.target.value })}
                />
              </div>

              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='publication-schedule-time' className='text-muted-foreground text-xs font-normal'>
                  {t('Time')}
                </Label>
                <Input
                  id='publication-schedule-time'
                  type='time'
                  value={schedule.time}
                  onChange={(event) => onScheduleChange({ ...schedule, time: event.target.value })}
                />
              </div>
            </div>
          ) : (
            <Button
              type='button'
              variant='outline'
              className='w-full'
              disabled={publishDisabled || !canPublish}
              onClick={onPublishNow}
            >
              {t('Publish now')}
            </Button>
          )}
        </div>

        {/* The reason sits where the action would be, so a disabled control is never a dead end. */}
        <p className='text-muted-foreground mt-auto text-xs'>
          {!chosen
            ? t('No target account assigned. Save to Content Bank as a draft, or choose a connected account above to schedule or publish.')
            : !canPublish
              ? t('This account cannot publish yet. Connect it through Instagram first; you can still save the post as a draft.')
              : schedule.enabled
                ? t('This post is published at the date and time above. Save it as a draft first if the copy is not final.')
                : t('Save this post as a draft, or publish it to Instagram now.')}
        </p>
      </div>
    </div>
  )
}

export default PublicationStep

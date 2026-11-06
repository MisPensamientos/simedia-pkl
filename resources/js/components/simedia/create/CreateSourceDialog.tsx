import { useState } from 'react'

import { CaretDownIcon, InstagramLogoIcon, NewspaperIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { cn } from '@/lib/utils'

export type ReferenceKind = 'news' | 'instagram'

const SOURCES: { value: ReferenceKind; label: string; description: string; icon: typeof NewspaperIcon }[] = [
  {
    value: 'news',
    label: 'From an article',
    description: 'Start from a published story',
    icon: NewspaperIcon
  },
  {
    value: 'instagram',
    label: 'From Instagram',
    description: 'Reuse one of your own posts',
    icon: InstagramLogoIcon
  }
]

const SCOPE_LABELS = { national: 'Nasional', local: 'Lokal' } as const

/**
 * Source picker, shown after the mode step when the draft is generated.
 *
 * A row only selects its source: the panel underneath holds the slide count and whether the
 * reference is national or local. Next advances once a source is chosen and the count is valid,
 * so both sources can be compared before committing.
 *
 * Typing past five is corrected as it is typed rather than rejected after the fact, so the field
 * can never show a count the draft cannot hold.
 */
export const CreateSourceDialog = ({
  onSelect,
  onBack,
  onClose
}: {
  onSelect: (kind: ReferenceKind, slideCount: number, scope: 'national' | 'local') => void
  onBack: () => void
  onClose: () => void
}) => {
  const [selected, setSelected] = useState<ReferenceKind | null>(null)
  const [slides, setSlides] = useState('1')
  const [isLocal, setIsLocal] = useState(false)
  const slideCount = Number.parseInt(slides, 10)
  // Posts have no scope switch: they follow the account's province, so the choice only exists for
  // articles and is always sent for a post as the local edition it effectively is.
  const canNext = Boolean(selected) && slideCount > 0
  const scope = isLocal || selected === 'instagram' ? 'local' : 'national'

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[510px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Choose a source</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>
            Start the draft from an article or an Instagram post.
          </DialogDescription>
        </div>

        <ul className='border-border flex flex-col border-t'>
          {SOURCES.map((source) => {
            const active = selected === source.value
            const rowId = `source-${source.value}`
            const panelId = `${rowId}-panel`

            return (
              <li key={source.value} className='border-border border-b last:border-b-0'>
                <button
                  id={rowId}
                  type='button'
                  aria-expanded={active}
                  aria-controls={active ? panelId : undefined}
                  onClick={() => setSelected(source.value)}
                  className={cn(
                    'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                    active ? 'bg-muted' : 'hover:bg-muted/60'
                  )}
                >
                  <source.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

                  <span className='flex min-w-0 flex-1 flex-col'>
                    <span className='text-foreground text-sm font-medium'>{source.label}</span>
                    <span className='text-muted-foreground text-xs'>{source.description}</span>
                  </span>

                  <CaretDownIcon
                    aria-hidden='true'
                    className={cn(
                      'text-muted-foreground size-4 shrink-0 transition-transform',
                      active && 'rotate-180'
                    )}
                  />
                </button>

                {active && (
                  <div
                    id={panelId}
                    role='region'
                    aria-labelledby={rowId}
                    className='border-border bg-muted/40 flex flex-col gap-3 border-t px-5 py-3'
                  >
                    {/* The count and the scope share one row so the panel costs a single line;
                        `flex-wrap` keeps them from overflowing once the dialog is phone-width. */}
                    <div className='flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-2'>
                      <div className='flex items-center gap-2'>
                        <Label htmlFor='source-slide-count' className='text-sm font-medium'>
                          Slides
                        </Label>
                        <Input
                          id='source-slide-count'
                          type='number'
                          inputMode='numeric'
                          min={1}
                          max={MAX_SLIDES}
                          step={1}
                          value={slides}
                          onChange={(event) => setSlides(clampSlideCount(event.target.value))}
                          className='h-9 w-16 text-center'
                        />
                      </div>

                      {selected === 'news' ? (
                        <div className='flex items-center gap-2 text-sm'>
                          <span className={isLocal ? 'text-muted-foreground' : 'text-foreground'}>
                            {SCOPE_LABELS.national}
                          </span>
                          <Switch
                            checked={isLocal}
                            onCheckedChange={(checked) => setIsLocal(checked)}
                            aria-label={`Scope: ${SCOPE_LABELS[scope]}`}
                          />
                          <span className={isLocal ? 'text-foreground' : 'text-muted-foreground'}>
                            {SCOPE_LABELS.local}
                          </span>
                        </div>
                      ) : null}
                    </div>
                  </div>
                )}
              </li>
            )
          })}
        </ul>

        <div className='border-border flex items-center justify-between border-t px-5 py-3'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onBack}>
            Prev
          </Button>

          <Button
            type='button'
            size='sm'
            className='h-8 px-2 text-sm'
            disabled={!canNext}
            onClick={() => selected && onSelect(selected, slideCount, scope)}
          >
            Next
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateSourceDialog

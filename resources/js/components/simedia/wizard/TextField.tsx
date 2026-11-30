import { useState } from 'react'

import { AutoGrowTextarea } from '@/components/simedia/wizard/AutoGrowTextarea'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Slider } from '@/components/ui/slider'
import { Switch } from '@/components/ui/switch'
import { ScrollArea } from '@/components/ui/scroll-area'
import { ptToTextStylePercent, textStylePt, textStylePtRange } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { TextStyleKey } from '@/types/wizard'

/**
 * One editor column: label, auto-growing textarea, and a size slider directly beneath it.
 *
 * The size control shows the template's type size in points, with a compact number input and a
 * full-width slider. The draft still stores a percentage; the helpers convert at the edge.
 */
export const TextField = ({
  fieldKey,
  label,
  value,
  percent,
  onChange,
  onPercentChange,
  maxRows = 6,
  scrollable = false,
  scrollAreaClassName,
  placeholder,
  showSize = true,
  hint,
  invalid = false,
  idPrefix = 'text-field',
  slideIndex,
  readOnly = false,
  onHook,
  onShorten,
  rewriting = null,
  rewriteBusy = false,
  canHook = false,
  canShorten = false,
  enabled = true,
  onEnabledChange,
  className,
  baseFontSizePt = null
}: {
  fieldKey: TextStyleKey
  label: string
  value: string
  percent: number
  onChange: (value: string) => void
  onPercentChange: (percent: number) => void
  maxRows?: number
  /** Put the textarea in the shadcn ScrollArea once it reaches its visible height. */
  scrollable?: boolean
  /** Extra height/overflow classes for the scrollable textarea wrapper. */
  scrollAreaClassName?: string
  placeholder?: string
  showSize?: boolean
  /** Small trailing note beside the label, e.g. "(optional)". */
  hint?: string
  /** Draws the destructive outline while the field is still empty after a blocked Next. */
  invalid?: boolean
  /** Deterministic id root, so the validation notice can point at this exact field. */
  idPrefix?: string
  /** Position of the slide this field edits; makes the id unique across carousel slides. */
  slideIndex?: number
  /** Static template field: no editing, no rewrite actions. */
  readOnly?: boolean
  /** Rewrite the field as a short hook; hidden when the caller has no action. */
  onHook?: () => void
  /** Shorten the field without changing its field. */
  onShorten?: () => void
  /** Which rewrite is running for this field, if any. */
  rewriting?: 'hook' | 'shorten' | null
  /** A rewrite on any field is running, so every action stays disabled. */
  rewriteBusy?: boolean
  canHook?: boolean
  canShorten?: boolean
  /** When false, hides the input and size slider so the slot can be turned off per slide. */
  enabled?: boolean
  onEnabledChange?: (enabled: boolean) => void
  className?: string
  /** The template role's own font size in pt, when it declares one. */
  baseFontSizePt?: number | null
}) => {
  // A stable id, not : the validation notice addresses fields by id across tabs.
  const baseId = idPrefix === "text-field" ? `text-field-${fieldKey}` : idPrefix
  // Slide fields repeat per slide, so the position is part of the id the notice targets.
  const id = slideIndex === undefined ? baseId : `${baseId}-${slideIndex}`
  const sizeId = `${id}-size`
  const range = textStylePtRange(fieldKey, baseFontSizePt)
  const fontPt = textStylePt(fieldKey, percent, baseFontSizePt)
  const [sizeDraft, setSizeDraft] = useState<string | null>(null)
  const sliderPt = Math.min(range.max, Math.max(range.min, fontPt))
  const textarea = (
    <AutoGrowTextarea
      id={id}
      rows={1}
      maxRows={scrollable ? 100 : maxRows}
      value={value}
      readOnly={readOnly}
      placeholder={placeholder}
      onChange={(event) => onChange(event.target.value)}
      aria-invalid={invalid || undefined}
      className={cn(
        readOnly && 'cursor-default opacity-70',
        // One grey fill for every editor field, matching the plain inputs above the textareas;
        // the dark variant is repeated because the textarea primitive sets its own dark fill.
        'bg-muted dark:bg-muted min-h-11 resize-none rounded-lg',
        // The empty-field outline outranks hover and focus, so a filled-in field is the only
        // thing that clears it.
        invalid &&
          'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30'
      )}
    />
  )

  return (
    <div className={cn('flex flex-col gap-2', className)}>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <Label htmlFor={id} className='min-w-0 text-sm font-medium break-words whitespace-normal'>
          {label}
          {hint ? <span className='text-muted-foreground text-xs font-normal'>{hint}</span> : null}
        </Label>

        <div className='flex shrink-0 items-center gap-1.5'>
          {enabled && (onHook || onShorten) ? (
            <div className='flex shrink-0 items-center gap-1'>
              {onHook && canHook ? (
                <Button
                  type='button'
                  variant='ghost'
                  size='xs'
                  disabled={rewriteBusy}
                  onClick={onHook}
                >
                  {rewriting === 'hook' ? 'Making hook…' : 'Hook'}
                </Button>
              ) : null}
              {onShorten && canShorten ? (
                <Button
                  type='button'
                  variant='ghost'
                  size='xs'
                  disabled={rewriteBusy}
                  onClick={onShorten}
                >
                  {rewriting === 'shorten' ? 'Shortening…' : 'Shorten'}
                </Button>
              ) : null}
            </div>
          ) : null}

          {onEnabledChange ? (
            <Switch
              id={`${id}-enabled`}
              aria-label={`Show ${label}`}
              checked={enabled}
              disabled={readOnly}
              onCheckedChange={onEnabledChange}
            />
          ) : null}
        </div>
      </div>

      {enabled ? (
        <>
          {scrollable ? <ScrollArea className={cn('h-[10rem]', scrollAreaClassName)}>{textarea}</ScrollArea> : textarea}

          {showSize && (
            <div className='flex flex-col gap-1.5'>
              <div className='flex items-center justify-between gap-2'>
                <Label htmlFor={sizeId} className='text-muted-foreground text-xs font-normal'>
                  Font size (pt)
                </Label>
                <Input
                  id={sizeId}
                  type='number'
                  min={1}
                  max={500}
                  value={sizeDraft ?? String(fontPt)}
                  disabled={readOnly}
                  onChange={(event) => {
                    const raw = event.target.value
                    setSizeDraft(raw)

                    if (raw.trim() === '') return
                    const nextPt = Number(raw)

                    if (Number.isFinite(nextPt) && nextPt > 0) {
                      onPercentChange(ptToTextStylePercent(fieldKey, Math.min(500, Math.max(1, nextPt)), baseFontSizePt))
                    }
                  }}
                  onBlur={() => setSizeDraft(null)}
                  onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                      event.currentTarget.blur()
                    }
                  }}
                  className='h-8 w-20 font-mono text-xs tabular-nums'
                />
              </div>

              <Slider
                value={[sliderPt]}
                min={range.min}
                max={range.max}
                step={1}
                disabled={readOnly}
                onValueChange={(next) => {
                  const first = Array.isArray(next) ? next[0] : next

                  if (typeof first === 'number') {
                    setSizeDraft(null)
                    onPercentChange(ptToTextStylePercent(fieldKey, first, baseFontSizePt))
                  }
                }}
                aria-label={`${label} font size in pt`}
                className='w-full min-w-0'
              />
            </div>
          )}
        </>
      ) : null}
    </div>
  )
}

export default TextField

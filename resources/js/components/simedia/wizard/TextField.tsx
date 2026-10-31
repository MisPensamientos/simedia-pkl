import { useId } from 'react'

import { AutoGrowTextarea } from '@/components/simedia/wizard/AutoGrowTextarea'
import { Label } from '@/components/ui/label'
import { Slider } from '@/components/ui/slider'
import { TEXT_STYLE_FIELDS } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { TextStyleKey } from '@/types/wizard'

const fieldFor = (key: TextStyleKey) => TEXT_STYLE_FIELDS.find((field) => field.key === key)!

/**
 * One editor column: label, auto-growing textarea, and a size slider directly beneath it.
 *
 * The size control is a slider the width of the field rather than a spinbox beside it. Five of these
 * columns share a 439px-tall panel, so a separate control column would have cost more height than
 * the copy it controls. The value is a percentage because that is what the draft stores.
 */
export const TextField = ({
  fieldKey,
  label,
  value,
  percent,
  onChange,
  onPercentChange,
  maxRows = 6,
  placeholder,
  className
}: {
  fieldKey: TextStyleKey
  label: string
  value: string
  percent: number
  onChange: (value: string) => void
  onPercentChange: (percent: number) => void
  maxRows?: number
  placeholder?: string
  className?: string
}) => {
  const id = useId()
  const sizeId = useId()
  const field = fieldFor(fieldKey)

  return (
    <div className={cn('flex flex-col gap-2', className)}>
      <Label htmlFor={id} className='text-sm font-medium'>
        {label}
      </Label>

      <AutoGrowTextarea
        id={id}
        rows={1}
        maxRows={maxRows}
        value={value}
        placeholder={placeholder}
        onChange={(event) => onChange(event.target.value)}
        className='min-h-11 resize-none rounded-lg'
      />

      <div className='flex items-center gap-3'>
        <Label htmlFor={sizeId} className='text-muted-foreground shrink-0 text-xs font-normal'>
          Size
        </Label>

        <Slider
          id={sizeId}
          value={[percent]}
          min={field.minPercent}
          max={field.maxPercent}
          step={1}
          onValueChange={(next) => {
            const first = Array.isArray(next) ? next[0] : next

            if (typeof first === 'number') {
              onPercentChange(first)
            }
          }}
          aria-label={`${label} size in percent`}
          className='min-w-0 flex-1'
        />

        <span className='text-muted-foreground w-10 shrink-0 text-right font-mono text-xs tabular-nums'>
          {percent}%
        </span>
      </div>
    </div>
  )
}

export default TextField

import { useLocale } from '@/components/LocaleProvider'
import { GlobeIcon, PencilSimpleLineIcon, SparkleIcon, UploadSimpleIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

export type CreateMode = 'manual' | 'ai' | 'google_image' | 'upload'

const MODES: { value: CreateMode; label: string; description: string; icon: typeof PencilSimpleLineIcon; available: boolean }[] = [
  {
    value: 'manual',
    label: 'Manual',
    description: 'Write your own post',
    icon: PencilSimpleLineIcon,
    available: true
  },
  {
    value: 'upload',
    label: 'Upload media + AI copy',
    description: 'Upload photo, carousel, or video and post to selected accounts with varied AI copy',
    icon: UploadSimpleIcon,
    available: true
  },
  {
    value: 'ai',
    label: 'Generate with AI',
    description: 'Describe the post and let AI draft it',
    icon: SparkleIcon,
    available: true
  },
  {
    value: 'google_image',
    label: 'AI + Google Images',
    description: 'Let AI draft the copy and fetch matching images from Google',
    icon: GlobeIcon,
    available: true
  }
]

/**
 * Mode step of the setup.
 *
 * Rows, not cards: at two options a list is faster to scan than a grid of tiles, and no icon needs
 * a box around it. The slide count lives on the Reference step, beside the source it will shape.
 */
export const CreateModeDialog = ({
  selected,
  multiAccount = false,
  hideManual = false,
  onSelect
}: {
  selected: CreateMode | null
  multiAccount?: boolean
  hideManual?: boolean
  onSelect: (mode: CreateMode) => void
}) => {
  const { t, tText } = useLocale()
  const visibleModes = hideManual
    ? MODES.filter((mode) => mode.value !== 'manual' && mode.value !== 'upload')
    : MODES

  return (
  <ul className='border-border my-auto flex flex-col'>
    {visibleModes.map((mode) => {
      const disabled = !mode.available || (multiAccount && mode.value === 'manual')
      const active = selected === mode.value && !disabled

      return (
        <li key={mode.value} className='border-border border-b last:border-b-0'>
          <div
            className={cn(
              'flex w-full items-center gap-3 px-5 py-3 transition-colors',
              !disabled ? (active ? 'bg-muted' : 'hover:bg-muted/60') : 'opacity-55'
            )}
          >
            <button
              type='button'
              disabled={disabled}
              aria-pressed={active}
              onClick={() => onSelect(mode.value)}
              className={cn(
                'focus-visible:ring-ring flex min-w-0 flex-1 items-center gap-3 text-left focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                disabled && 'cursor-not-allowed'
              )}
            >
              <mode.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

              <span className='flex min-w-0 flex-1 flex-col'>
                <span className='text-foreground text-sm font-medium'>{tText(mode.label)}</span>
                <span className='text-muted-foreground text-xs'>
                  {multiAccount && mode.value === 'manual'
                    ? t('Available for a single account only')
                    : tText(mode.description)}
                </span>
              </span>
            </button>

            {active ? (
              <span
                aria-hidden='true'
                className='border-primary bg-primary flex size-4 shrink-0 items-center justify-center rounded-full border'
              >
                <span className='bg-primary-foreground size-1.5 rounded-full' />
              </span>
            ) : null}

            {!mode.available ? (
              <span className='text-muted-foreground shrink-0 text-[11px]'>{t('Soon')}</span>
            ) : null}
          </div>
        </li>
      )
    })}
  </ul>
  )
}

export default CreateModeDialog

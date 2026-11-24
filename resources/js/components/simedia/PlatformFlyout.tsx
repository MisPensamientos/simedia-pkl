import { Popover as PopoverPrimitive } from '@base-ui/react/popover'
import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'

import { platforms } from '@/configs/platforms'
import { cn } from '@/lib/utils'
import type { Platform } from '@/configs/platforms'

/**
 * Platform menu for the Create action, attached to the rail rather than floating over the page.
 *
 * The panel drops below the Create row and is aligned to that row's left edge, so it reads as part
 * of the rail the way a menu under a nav item should. The popup is portalled into the rail itself
 * instead of `document.body`: Base UI requires a `Popover.Portal` and escapes ancestors that clip,
 * so passing the rail as the portal container is what keeps the panel inside the sidebar while
 * still giving the primitive its portal. `container` is read on open, and the caller only mounts
 * this while the rail exists.
 *
 * The dialog and the widened rail live and die together: the `open` state is owned by the caller,
 * so the outside-press dismiss the popover already performs is also what returns the rail to icons.
 * No overlay is used for that — an overlay wide enough to catch every outside click would sit over
 * the rail too, and then the destinations beside the menu could not be clicked at all.
 * Escape closes it and returns focus to the trigger.
 *
 * Only Instagram can start the wizard; the rest are listed with `Read only` because they have no
 * connection or publication path yet.
 */
export const PlatformFlyout = ({
  open,
  onOpenChange,
  trigger,
  children,
  side = 'bottom',
  align = 'start',
  container
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  trigger: React.ReactElement
  children?: React.ReactNode
  side?: 'top' | 'bottom' | 'left' | 'right'
  align?: 'start' | 'center' | 'end'
  /** Where the popup is mounted: the rail for the sidebar, `document.body` for the header. */
  container?: HTMLElement | null
}) => {
  const { openCreate } = useCreate()
  const { t } = useLocale()

  const choose = (platform: Platform): void => {
    if (platform.readOnly) {
      return
    }

    onOpenChange(false)
    openCreate()
  }

  return (
    <PopoverPrimitive.Root open={open} onOpenChange={onOpenChange} modal={false}>
      <PopoverPrimitive.Trigger render={trigger}>{children}</PopoverPrimitive.Trigger>

      <PopoverPrimitive.Portal container={container ?? undefined}>
        <PopoverPrimitive.Positioner
          side={side}
          align={align}
          // The row sits 8px inside the rail; the same gap below it keeps the panel clear of the
          // row while staying flush with the rail it belongs to.
          sideOffset={8}
          className='isolate z-40'
        >
          <PopoverPrimitive.Popup
            data-slot='create-flyout'
            className='bg-popover text-popover-foreground border-border flex w-56 flex-col gap-0.5 rounded-md border p-1 text-sm shadow-md'
          >
            {platforms.map((platform) => (
              <button
                key={platform.value}
                type='button'
                disabled={platform.readOnly}
                onClick={() => choose(platform)}
                className={cn(
                  'focus-visible:ring-ring flex w-full items-center gap-2.5 rounded-md px-2 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none',
                  platform.readOnly
                    ? 'text-muted-foreground cursor-not-allowed'
                    : 'hover:bg-muted text-foreground'
                )}
              >
                <platform.icon aria-hidden='true' className='size-4 shrink-0' />
                <span className='min-w-0 flex-1 truncate'>{platform.label}</span>
                {platform.readOnly ? (
                  <span className='text-muted-foreground shrink-0 text-[11px]'>{t('Read only')}</span>
                ) : null}
              </button>
            ))}
          </PopoverPrimitive.Popup>
        </PopoverPrimitive.Positioner>
      </PopoverPrimitive.Portal>
    </PopoverPrimitive.Root>
  )
}

export default PlatformFlyout

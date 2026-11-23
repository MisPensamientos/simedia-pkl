import {
  CheckCircleIcon,
  CircleNotchIcon,
  FileIcon,
  PaperPlaneTiltIcon,
  ProhibitIcon,
  WarningCircleIcon,
  XCircleIcon
} from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

type Status = 'Draft' | 'Pending' | 'Sending' | 'Published' | 'Failed' | 'Unknown' | 'Cancelled'

const STATUS: Record<Status, { icon: typeof CheckCircleIcon; className: string; motion?: string }> = {
  Published: { icon: CheckCircleIcon, className: 'text-brand' },
  Draft: { icon: FileIcon, className: 'text-foreground' },
  Pending: { icon: CircleNotchIcon, className: 'text-foreground', motion: 'animate-spin' },
  Sending: { icon: PaperPlaneTiltIcon, className: 'text-brand', motion: 'animate-pulse' },
  Failed: { icon: XCircleIcon, className: 'text-destructive' },
  Unknown: { icon: WarningCircleIcon, className: 'text-foreground' },
  Cancelled: { icon: ProhibitIcon, className: 'text-muted-foreground' }
}

/** One status glyph. The accessible name carries the words the badge used to show. */
export const ContentStatusIcon = ({
  state,
  className,
  iconClassName = 'size-4'
}: {
  state: string
  className?: string
  iconClassName?: string
}) => {
  const entry = STATUS[state as Status] ?? STATUS.Unknown
  const Icon = entry.icon

  return (
    <span
      role='img'
      aria-label={state}
      title={state}
      className={cn('inline-flex items-center justify-center', entry.className, className)}
    >
      <Icon
        aria-hidden='true'
        className={cn(iconClassName, entry.motion, entry.motion && 'motion-reduce:animate-none')}
        weight={state === 'Published' || state === 'Failed' || state === 'Draft' ? 'fill' : 'regular'}
      />
    </span>
  )
}

export default ContentStatusIcon

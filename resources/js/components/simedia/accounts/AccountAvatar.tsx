import { UserIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/** One account avatar everywhere: the real photo, or a neutral person silhouette when missing. */
export const AccountAvatar = ({
  src,
  className,
  iconClassName
}: {
  src: string | null | undefined
  className?: string
  iconClassName?: string
}) => {
  if (src) {
    return <img src={src} alt='' decoding='async' loading='lazy' className={cn('shrink-0 rounded-full object-cover', className)} />
  }

  return (
    <span aria-hidden='true' className={cn('bg-muted text-muted-foreground flex shrink-0 items-center justify-center rounded-full', className)}>
      <UserIcon aria-hidden='true' className={cn('size-[55%]', iconClassName)} />
    </span>
  )
}

export default AccountAvatar

import { useEffect, useState } from 'react'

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
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    setFailed(false)
  }, [src])

  if (src && !failed) {
    return (
      <img
        src={src}
        alt=''
        decoding='async'
        loading='lazy'
        referrerPolicy='no-referrer'
        onError={() => setFailed(true)}
        className={cn('bg-muted ring-border/60 shrink-0 rounded-full object-cover ring-1', className)}
      />
    )
  }

  return (
    <span aria-hidden='true' className={cn('bg-muted text-muted-foreground flex shrink-0 items-center justify-center rounded-full', className)}>
      <UserIcon aria-hidden='true' className={cn('size-[55%]', iconClassName)} />
    </span>
  )
}

export default AccountAvatar

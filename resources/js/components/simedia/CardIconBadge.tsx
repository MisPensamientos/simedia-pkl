import type { ReactNode } from 'react'

import {
  GlobeIcon,
  InstagramLogoIcon,
  NewspaperClippingIcon,
  PlayIcon,
  TiktokLogoIcon,
  XLogoIcon,
  YoutubeLogoIcon
} from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

const PLATFORM_LABELS: Record<string, string> = {
  article: 'Article',
  instagram: 'Instagram',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  x: 'X',
  vimeo: 'Vimeo',
  web: 'Web'
}

/**
 * Uniform icon-only corner badge for preview and detail cards.
 *
 * Keeps every overlay marker at one consistent 28px circle with a 16px icon and semantic surface
 * tokens so cards stay calm in both light and dark themes.
 */
export const CardIconBadge = ({
  label,
  children,
  className
}: {
  label: string
  children: ReactNode
  className?: string
}) => (
  <span
    role='img'
    aria-label={label}
    title={label}
    className={cn(
      'bg-background/90 text-foreground flex size-7 items-center justify-center rounded-full shadow-sm backdrop-blur-xs',
      className
    )}
  >
    {children}
  </span>
)

export const SourcePlatformIcon = ({
  platform,
  className = 'size-4'
}: {
  platform: string
  className?: string
}) => {
  const key = platform.toLowerCase()
  const label = PLATFORM_LABELS[key] ?? platform

  const icon =
    key === 'article' ? (
      <NewspaperClippingIcon aria-hidden='true' className={className} />
    ) : key === 'instagram' ? (
      <InstagramLogoIcon aria-hidden='true' className={className} />
    ) : key === 'tiktok' ? (
      <TiktokLogoIcon aria-hidden='true' className={className} />
    ) : key === 'youtube' ? (
      <YoutubeLogoIcon aria-hidden='true' className={className} />
    ) : key === 'x' ? (
      <XLogoIcon aria-hidden='true' className={className} />
    ) : key === 'vimeo' ? (
      <PlayIcon aria-hidden='true' className={className} weight='fill' />
    ) : (
      <GlobeIcon aria-hidden='true' className={className} />
    )

  return (
    <span role='img' aria-label={label} title={label} className='inline-flex shrink-0 items-center justify-center'>
      {icon}
    </span>
  )
}

export const sourcePlatformLabel = (platform: string): string =>
  PLATFORM_LABELS[platform.toLowerCase()] ?? platform

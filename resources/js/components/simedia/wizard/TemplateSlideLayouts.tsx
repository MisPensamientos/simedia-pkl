import type { CSSProperties } from 'react'

import { ArrowRightIcon, BellIcon, BookmarkSimpleIcon, PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

export const SIDE_INSET = '7%'

export type TemplateSlideRole = 'cover' | 'content' | 'cta' | 'single'

export type TemplateSlideTokens = {
  tagFont: string
  tagPadY: string
  tagPadX: string
  titleFont: string
  bodyFont: string
  contentTitleFont: string
  contentBodyFont: string
  ctaBody: string
  ctaButtonFont: string
  ctaButtonPadY: string
  ctaButtonPadX: string
  ctaButtonGap: string
  coverGap: string
  summaryGap: string
  contentGap: string
  copyBottomGap: string
  footerFont: string
  footerPadLeft: string
  footerPadRight: string
  footerGap: string
  footerArrow: string
}

/**
 * Category badge: an outlined pill, no fill.
 *
 * The canvas is exported to an image, so nothing decorative is used to make the text readable —
 * only a solid stroke and solid ink, both of which survive that export.
 */
export const Tag = ({ children, t }: { children: string; t: TemplateSlideTokens }) => (
  <span
    className='inline-flex w-fit items-center uppercase'
    style={{
      backgroundColor: 'var(--template-tag-bg)',
      color: 'var(--template-ink)',
      border: '1px solid var(--template-accent)',
      fontSize: t.tagFont,
      fontWeight: 700,
      letterSpacing: '0.06em',
      lineHeight: 1,
      padding: `${t.tagPadY} ${t.tagPadX}`,
      borderRadius: '999px',
      whiteSpace: 'nowrap'
    }}
  >
    {children}
  </span>
)

export const Footer = ({ label, handle, t }: { label: string; handle: string; t: TemplateSlideTokens }) => (
  <div className='relative z-10 grid' style={{ gridTemplateRows: '24% 44% 32%' }}>
    <div />
    <div
      className='flex items-center justify-between'
      style={{
        marginLeft: SIDE_INSET,
        marginRight: SIDE_INSET,
        paddingLeft: t.footerPadLeft,
        paddingRight: t.footerPadRight,
        gap: t.footerGap,
        boxSizing: 'border-box',
        fontSize: t.footerFont,
        // The frame takes the template's accent; the band behind it is the template's own tint,
        // so the footer reads as the same family as the news label above it.
        border: '1px solid var(--template-accent)',
        backgroundColor: 'var(--template-footer-bg)'
      }}
    >
      <span className='flex min-w-0 items-center font-medium whitespace-nowrap' style={{ gap: t.footerGap, lineHeight: 1 }}>
        {label}
        <span
          aria-hidden='true'
          className='flex shrink-0 items-center justify-center rounded-full bg-white text-black'
          style={{ width: t.footerArrow, height: t.footerArrow }}
        >
          <ArrowRightIcon className='size-[55%]' />
        </span>
      </span>
      <span className='shrink-0 font-medium text-white' style={{ lineHeight: 1 }}>
        {handle}
      </span>
    </div>
    <div />
  </div>
)

export const CreditLines = ({ lines, className }: { lines: string[]; className?: string }) => {
  if (lines.length === 0) {
    return null
  }

  return (
    <div
      className={cn('flex w-fit max-w-full flex-col gap-[0.5cqw] rounded-[0.6cqw] px-[1.8cqw] py-[1cqw] text-white', className)}
      style={{ background: 'rgba(0,0,0,0.55)', fontSize: '1.7cqw', lineHeight: 1.25 }}
    >
      {lines.map((line) => <span key={line}>{line}</span>)}
    </div>
  )
}

export const InstaDeckCard = ({
  role,
  title,
  showTitle = true,
  body,
  handle,
  t
}: {
  role: TemplateSlideRole
  title: string
  showTitle?: boolean
  body: string
  handle: string
  t: TemplateSlideTokens
}) => {
  const brand = handle.replace(/^@/, '').toUpperCase()
  const isCover = role === 'cover' || role === 'single'
  const isClosing = role === 'cta'
  const cardStyle: CSSProperties = isCover
    ? { left: '4%', right: '4%', bottom: '10%', maxHeight: '78%' }
    : isClosing
      ? { left: '3%', right: '3%', bottom: '9%', maxHeight: '72%' }
      : { left: '6%', right: '6%', bottom: '8%', maxHeight: '58%' }
  const titleSize = isCover ? `calc(${t.titleFont} * 1.26)` : `calc(${t.contentTitleFont} * 1.17)`
  const pill = (label: string, Icon: typeof BookmarkSimpleIcon) => (
    <span
      key={label}
      className='inline-flex items-center justify-center gap-[1.2cqw] rounded-full border border-black/70 px-[3cqw] py-[2cqw]'
      style={{ fontSize: '2.35cqw', fontWeight: 600, lineHeight: 1 }}
    >
      <Icon aria-hidden='true' style={{ width: '3.1cqw', height: '3.1cqw' }} />
      {label}
    </span>
  )

  return (
    <div className='absolute inset-0 z-10'>
      <div
        className='absolute flex flex-col overflow-hidden bg-white p-[4.5cqw] text-black'
        style={cardStyle}
      >
        {showTitle ? (
          <p
            className='mt-[2cqw] break-words font-semibold'
            style={{ fontSize: titleSize, lineHeight: 1.02, letterSpacing: '-0.035em', margin: 0, textWrap: 'balance' }}
          >
            {title || (isClosing ? 'Kesimpulan' : 'Judul utama')}
          </p>
        ) : null}

        {role === 'content' && body ? (
          <p
            className='mt-[2.4cqw] break-words'
            style={{ fontSize: t.contentBodyFont, lineHeight: 1.38, margin: 0, textWrap: 'pretty' }}
          >
            {body}
          </p>
        ) : null}

        {isClosing ? (
          <div className='mt-[3cqw] flex flex-wrap gap-[2cqw]'>
            {pill('Simpan', BookmarkSimpleIcon)}
            {pill('Bagikan', PaperPlaneTiltIcon)}
            {pill('Notifikasi', BellIcon)}
          </div>
        ) : null}

        {brand ? (
          <span
            className='mt-[3cqw] ml-auto uppercase'
            style={{ fontSize: '2.4cqw', fontWeight: 800, letterSpacing: '-0.02em', lineHeight: 1 }}
          >
            {brand}
          </span>
        ) : null}
      </div>
    </div>
  )
}

export const ClosingPanel = ({
  title,
  showTitle = true,
  body,
  t
}: {
  title: string
  showTitle?: boolean
  body: string
  t: TemplateSlideTokens
}) => (
  <div
    className='relative z-10 flex h-full flex-col justify-end'
    style={{ padding: `0 ${SIDE_INSET} 7%`, gap: t.ctaButtonGap }}
  >
    <div style={{ display: 'flex', flexDirection: 'column', gap: t.summaryGap }}>
      {showTitle ? (
        <p
          className='font-extrabold break-words'
          style={{
            color: 'var(--template-ink)',
            fontSize: t.contentTitleFont,
            lineHeight: 1.05,
            letterSpacing: '-0.04em',
            margin: 0,
            textWrap: 'balance'
          }}
        >
          {title || 'Kesimpulan'}
        </p>
      ) : null}
      {body ? (
        <p
          className='break-words text-white'
          style={{ fontSize: t.ctaBody, lineHeight: 1.42, margin: 0, textWrap: 'pretty' }}
        >
          {body}
        </p>
      ) : null}
    </div>

    <div
      className='flex w-full items-center justify-between'
      style={{
        background: 'var(--template-accent)',
        color: 'var(--template-ink)',
        borderRadius: '0.9cqw',
        padding: `${t.ctaButtonPadY} ${t.ctaButtonPadX}`,
        boxSizing: 'border-box'
      }}
    >
      <span style={{ fontSize: t.ctaButtonFont, fontWeight: 700, lineHeight: 1 }}>Simpan &amp; Bagikan</span>
      <span aria-hidden='true' className='flex items-center justify-center' style={{ width: t.footerArrow, height: t.footerArrow }}>
        <ArrowRightIcon className='size-[65%]' />
      </span>
    </div>
  </div>
)

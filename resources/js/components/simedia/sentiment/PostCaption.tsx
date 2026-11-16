import { useEffect, useLayoutEffect, useRef, useState } from 'react'

/**
 * A long caption stays inside a fixed-height box: collapsed to six lines, then expanded into a
 * scrollable region. The dialog itself never grows to fit an unusually long caption.
 */
export const PostCaption = ({ text }: { text: string }) => {
  const body = useRef<HTMLDivElement | null>(null)
  const [expanded, setExpanded] = useState(false)
  const [overflowing, setOverflowing] = useState(false)

  useLayoutEffect(() => {
    const element = body.current

    if (element === null || expanded) {
      return
    }

    const check = () => setOverflowing(element.scrollHeight > element.clientHeight + 1)
    check()
    window.addEventListener('resize', check)

    return () => window.removeEventListener('resize', check)
  }, [text, expanded])

  useEffect(() => {
    if (!expanded && body.current !== null) {
      body.current.scrollTop = 0
    }
  }, [expanded])

  return (
    <div className='flex flex-col gap-1.5'>
      <div
        ref={body}
        id='post-caption-body'
        role={expanded ? 'region' : undefined}
        aria-label={expanded ? 'Post caption' : undefined}
        tabIndex={expanded ? 0 : undefined}
        className={
          overflowing || expanded
            ? expanded
              ? 'h-36 overflow-y-auto pr-2 text-sm leading-6 whitespace-pre-line [scrollbar-color:var(--border)_transparent] [scrollbar-width:thin]'
              : 'h-36 overflow-hidden text-sm leading-6 whitespace-pre-line'
            : 'max-h-36 overflow-hidden text-sm leading-6 whitespace-pre-line'
        }
      >
        {text}
      </div>

      {overflowing ? (
        <button
          type='button'
          aria-expanded={expanded}
          aria-controls='post-caption-body'
          onClick={() => setExpanded((current) => !current)}
          className='text-muted-foreground hover:text-foreground self-start text-xs underline underline-offset-4'
        >
          {expanded ? 'Show less' : 'Read more'}
        </button>
      ) : null}
    </div>
  )
}

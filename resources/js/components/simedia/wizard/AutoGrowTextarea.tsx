import { useCallback, useEffect, useRef } from 'react'
import type { ComponentProps } from 'react'

import { Textarea } from '@/components/ui/textarea'

type AutoGrowTextareaProps = ComponentProps<typeof Textarea> & {
  maxRows?: number
}

/**
 * A textarea whose height follows its content and never widens.
 *
 * The Detail step stacks five of these inside a 439px-tall column, so each one starts at a single
 * line and stops growing at `maxRows`, where it scrolls instead of pushing its neighbours away.
 */
export const AutoGrowTextarea = ({ className, maxRows = 6, rows = 1, value, ...props }: AutoGrowTextareaProps) => {
  const ref = useRef<HTMLTextAreaElement>(null)

  const resize = useCallback(() => {
    const element = ref.current

    if (!element) {
      return
    }

    const styles = window.getComputedStyle(element)
    const fontSize = Number.parseFloat(styles.fontSize)
    const lineHeight = Number.parseFloat(styles.lineHeight) || fontSize * 1.25
    const padding = Number.parseFloat(styles.paddingTop) + Number.parseFloat(styles.paddingBottom)
    const border = Number.parseFloat(styles.borderTopWidth) + Number.parseFloat(styles.borderBottomWidth)
    const minHeight = lineHeight * rows + padding + border
    const maxHeight = Number.isFinite(lineHeight) ? lineHeight * maxRows + padding + border : Infinity

    element.style.height = 'auto'

    const neededHeight = element.scrollHeight + border
    const nextHeight = Math.min(Math.max(neededHeight, minHeight), maxHeight)

    element.style.height = `${nextHeight}px`
    element.style.overflowY = neededHeight > maxHeight + 1 ? 'auto' : 'hidden'
  }, [maxRows, rows])

  useEffect(() => {
    resize()
  }, [resize, value])

  useEffect(() => {
    const element = ref.current

    if (!element) {
      return
    }

    const observer = new ResizeObserver(resize)

    observer.observe(element)

    return () => observer.disconnect()
  }, [resize])

  return <Textarea ref={ref} rows={rows} value={value} className={className} {...props} />
}

export default AutoGrowTextarea

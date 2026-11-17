import { useRef, useState } from 'react'

import { toast } from 'sonner'

import { contentRequest } from '@/lib/content-generation'

export type RewriteField = 'cover_title' | 'slide_title' | 'opening' | 'explanation'
export type RewriteAction = 'hook' | 'shorten'

export const TEXT_REWRITE_LIMITS: Record<RewriteField, Record<RewriteAction, number>> = {
  cover_title: { hook: 60, shorten: 60 },
  slide_title: { hook: 50, shorten: 50 },
  opening: { hook: 180, shorten: 140 },
  explanation: { hook: 120, shorten: 100 }
}

type Pending = { field: RewriteField; action: RewriteAction } | null

const fit = (text: string, maxChars: number): string => {
  if (text.length <= maxChars) {
    return text
  }

  const cut = text.slice(0, maxChars)
  const space = cut.lastIndexOf(' ')

  return (space < 0 ? cut : cut.slice(0, space)).trim()
}

/**
 * One field rewrite at a time: the editor sends the current text and applies the model's answer.
 * The previous value is kept for Undo so a bad hook never costs the operator their copy.
 */
export const useTextRewrite = () => {
  const [pending, setPending] = useState<Pending>(null)
  const [last, setLast] = useState<{ apply: (value: string) => void; previous: string } | null>(null)
  const busy = useRef(false)

  const run = async ({
    field,
    action,
    value,
    onApply
  }: {
    field: RewriteField
    action: RewriteAction
    value: string
    onApply: (value: string) => void
  }): Promise<void> => {
    if (busy.current || value.trim() === '') {
      return
    }

    const previous = value.trim()
    const limit = TEXT_REWRITE_LIMITS[field][action]
    busy.current = true
    setPending({ field, action })

    try {
      const response = await contentRequest<{ data: { text: string } }>('POST', '/api/v1/text/rewrite', {
        action,
        field,
        text: previous,
        max_chars: limit
      })
      const next = fit(response.data.text.trim(), limit)

      if (next === '' || next === previous) {
        throw new Error('The model returned no usable rewrite.')
      }

      onApply(next)
      setLast({ apply: onApply, previous })
      toast.success(action === 'hook' ? 'Hook ready' : 'Shortened', {
        action: {
          label: 'Undo',
          onClick: () => {
            onApply(previous)
            setLast(null)
            toast.success('Reverted')
          }
        }
      })
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'The text could not be rewritten.')
    } finally {
      busy.current = false
      setPending(null)
    }
  }

  const undo = (): void => {
    if (last === null) {
      return
    }

    last.apply(last.previous)
    setLast(null)
    toast.success('Reverted')
  }

  return { run, undo, pending, canUndo: last !== null }
}

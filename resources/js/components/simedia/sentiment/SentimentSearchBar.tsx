import { MagnifyingGlassIcon, XIcon } from '@phosphor-icons/react'
import { Link } from '@inertiajs/react'
import type { FormEvent } from 'react'

import { Button } from '@/components/ui/button'
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group'
import { cn } from '@/lib/utils'

/**
 * One paid search, and the keywords already paid for.
 *
 * A saved keyword is a link, not a second search: switching back to a keyword already stored must
 * not spend the provider's credit again.
 */
export const SentimentSearchBar = ({
  keywords,
  selectedKeyword,
  value,
  searching,
  error,
  onValueChange,
  onSubmit
}: {
  keywords: string[]
  selectedKeyword: string | null
  value: string
  searching: boolean
  error: string | null
  onValueChange: (value: string) => void
  onSubmit: () => void
}) => {
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    if (!searching) {
      onSubmit()
    }
  }

  return (
    <section
      aria-labelledby='sentiment-search-title'
      className='border-border bg-card flex flex-col gap-4 rounded-xl border p-4 sm:p-5'
    >
      <form onSubmit={submit} className='flex flex-col gap-2 sm:flex-row sm:items-end'>
        <div className='flex min-w-0 grow flex-col gap-1.5'>
          <label
            id='sentiment-search-title'
            htmlFor='sentiment-keyword'
            className='text-muted-foreground text-xs font-medium'
          >
            Search posts by keyword
          </label>
          <InputGroup className='bg-muted h-11'>
            <InputGroupAddon>
              <MagnifyingGlassIcon aria-hidden='true' />
            </InputGroupAddon>
            <InputGroupInput
              id='sentiment-keyword'
              value={value}
              onChange={(event) => onValueChange(event.target.value)}
              placeholder='kalteng'
              autoComplete='off'
              aria-describedby={error === null ? undefined : 'sentiment-keyword-error'}
              aria-invalid={error !== null}
              disabled={searching}
            />
            {value !== '' && !searching ? (
              <InputGroupAddon align='inline-end'>
                <Button
                  type='button'
                  variant='ghost'
                  size='icon-xs'
                  aria-label='Clear keyword'
                  onClick={() => onValueChange('')}
                >
                  <XIcon aria-hidden='true' />
                </Button>
              </InputGroupAddon>
            ) : null}
          </InputGroup>
        </div>
        <Button type='submit' className='h-11 shrink-0' disabled={searching}>
          <MagnifyingGlassIcon aria-hidden='true' />
          {searching ? 'Searching…' : 'Search'}
        </Button>
      </form>

      {error !== null ? (
        <p id='sentiment-keyword-error' role='alert' className='text-destructive text-sm'>
          {error}
        </p>
      ) : null}

      {keywords.length > 0 ? (
        <div className='border-border flex flex-wrap items-center gap-2 border-t pt-3'>
          <span className='text-muted-foreground text-xs'>Searched</span>
          {keywords.map((keyword) => {
            const active = keyword === selectedKeyword

            return (
              <Link
                key={keyword}
                href={`/simedia/sentiment?keyword=${encodeURIComponent(keyword)}`}
                aria-current={active ? 'page' : undefined}
                className={cn(
                  'rounded-full border px-2.5 py-1 text-xs transition-colors',
                  active
                    ? 'border-foreground bg-foreground text-background'
                    : 'border-border text-muted-foreground hover:border-foreground hover:text-foreground'
                )}
              >
                {keyword}
              </Link>
            )
          })}
        </div>
      ) : null}
    </section>
  )
}

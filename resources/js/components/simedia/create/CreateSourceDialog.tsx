import { InstagramLogoIcon, NewspaperIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

export type ReferenceKind = 'news' | 'instagram'

const SOURCES: { value: ReferenceKind; label: string; description: string; icon: typeof NewspaperIcon }[] = [
  {
    value: 'news',
    label: 'From an article',
    description: 'Start from a published story',
    icon: NewspaperIcon
  },
  {
    value: 'instagram',
    label: 'From Instagram',
    description: 'Reuse one of your own posts',
    icon: InstagramLogoIcon
  }
]

/**
 * Source step of the setup.
 *
 * Two rows and nothing else. The slide count belongs to the mode step and the national/local choice
 * belongs to the reference step, so this screen asks the one question it is named for and reports
 * the choice immediately.
 *
 * `kind` starts null: nothing is preselected, because a reply the operator never gave is one the
 * step's own Next button would otherwise let them skip past.
 */
export const CreateSourceDialog = ({
  kind,
  onChange
}: {
  kind: ReferenceKind | null
  onChange: (kind: ReferenceKind) => void
}) => (
  <ul className='border-border my-auto flex flex-col'>
    {SOURCES.map((source) => {
      const active = kind === source.value

      return (
        <li key={source.value} className='border-border border-b last:border-b-0'>
          <button
            type='button'
            aria-pressed={active}
            onClick={() => onChange(source.value)}
            className={cn(
              'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
              active ? 'bg-muted' : 'hover:bg-muted/60'
            )}
          >
            <source.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

            <span className='flex min-w-0 flex-1 flex-col'>
              <span className='text-foreground text-sm font-medium'>{source.label}</span>
              <span className='text-muted-foreground text-xs'>{source.description}</span>
            </span>

            {active ? (
              <span
                aria-hidden='true'
                className='border-primary bg-primary flex size-4 shrink-0 items-center justify-center rounded-full border'
              >
                <span className='bg-primary-foreground size-1.5 rounded-full' />
              </span>
            ) : null}
          </button>
        </li>
      )
    })}
  </ul>
)

export default CreateSourceDialog

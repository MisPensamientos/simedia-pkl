import { Link } from '@inertiajs/react'
import { ImageSquareIcon, PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { relativeTime } from '@/lib/relative-time'
import type { Content } from '@/types/narvia-types'

/**
 * A strip because there are many drafts and few matter right now: a stack would push the feed down.
 *
 * The label sits under the picture, not on a scrim: a scrim needs a fixed dark colour the token rules forbid.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const DraftStrip = ({ contents }: { contents: Content[] }) => (
  <section className='flex flex-col gap-3' aria-labelledby='drafts-heading'>
    <div className='flex items-baseline justify-between gap-3'>
      <h2 id='drafts-heading' className='font-heading text-lg font-medium'>
        Drafts
      </h2>
      <span className='text-muted-foreground text-sm tabular-nums'>{contents.length}</span>
    </div>

    {contents.length === 0 ? (
      <SimediaEmptyState
        icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
        title='No drafts yet'
        description='Create content and it waits here until you publish it.'
      />
    ) : (
      <ul className='no-scrollbar -mx-1 flex scroll-pl-1 snap-x snap-mandatory gap-3 overflow-x-auto px-1 py-1'>
        {contents.map((content) => {
          const imageUrl = content.media_url ?? content.targets?.[0]?.preview_url

          return (
            <li key={content.id} className='w-[212px] shrink-0 snap-start'>
              <Link
                href={`/simedia/content/${content.id}`}
                className='flex h-full flex-col overflow-hidden rounded-xl bg-card ring-1 ring-foreground/10 transition-[box-shadow] hover:ring-ring/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
              >
                {imageUrl ? (
                  <img src={imageUrl} alt='' className='aspect-[4/5] w-full object-cover' />
                ) : (
                  <span className='bg-muted text-muted-foreground flex aspect-[4/5] items-center justify-center'>
                    <ImageSquareIcon aria-hidden='true' className='size-6' />
                  </span>
                )}

                <span className='flex flex-1 flex-col gap-1.5 px-3 py-2.5'>
                  <span className='line-clamp-2 text-sm leading-5 font-medium'>{content.title}</span>

                  <span className='mt-auto flex items-center justify-between gap-2'>
                    <span className='text-muted-foreground text-xs'>Draft</span>
                    <span className='text-muted-foreground text-xs'>
                      {content.updated_at ? relativeTime(content.updated_at) : null}
                    </span>
                  </span>
                </span>
              </Link>
            </li>
          )
        })}
      </ul>
    )}
  </section>
)

export default DraftStrip

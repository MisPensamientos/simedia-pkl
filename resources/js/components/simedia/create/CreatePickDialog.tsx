import { useState } from 'react'

import { CheckIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'
import type { InstagramPost, NewsItem } from '@/types/narvia-types'
import type { WizardReference } from '@/types/wizard'
import type { ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'

type PickItem = {
  id: string
  title: string
  meta: string
  imageUrl: string | null
}

const formatDay = (iso: string): string =>
  new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })

const newsItems = (news: NewsItem[]): PickItem[] =>
  news.map((item) => ({
    id: item.id,
    title: item.title,
    meta: `${item.source} · ${formatDay(item.publishedAt)}`,
    imageUrl: item.imageUrls[0] ?? null
  }))

const postItems = (posts: InstagramPost[]): PickItem[] =>
  posts.map((post) => ({
    id: post.id,
    title: post.headline,
    meta: `${post.handle} · ${post.type === 'Carousel' ? `${post.slideCount} slides` : 'Single image'}`,
    imageUrl: post.imageUrls[0] ?? null
  }))

/**
 * Reference picker, one dialog for both sources.
 *
 * Cards run in a horizontal strip: a reference is judged by its picture, and a row at 4:5 shows the
 * crop the draft will actually use. The strip scrolls on its own so the dialog height stays fixed.
 * "Start from scratch" is a full row, not a card, because it is not a reference.
 */
export const CreatePickDialog = ({
  kind,
  news,
  posts,
  onConfirm,
  onBack,
  onClose
}: {
  kind: ReferenceKind
  news: NewsItem[]
  posts: InstagramPost[]
  onConfirm: (reference: WizardReference) => void
  onBack: () => void
  onClose: () => void
}) => {
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const items = kind === 'news' ? newsItems(news) : postItems(posts)
  const noun = kind === 'news' ? 'article' : 'post'

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! max-h-[calc(100dvh-2rem)] gap-0 overflow-hidden p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Pick an {noun}</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>
            {kind === 'news'
              ? 'Choose the story this post will work from.'
              : 'Choose the post this draft will work from.'}
          </DialogDescription>
        </div>

        {items.length === 0 ? (
          <p className='text-muted-foreground border-border border-t px-5 py-10 text-center text-sm'>
            No {kind === 'news' ? 'articles' : 'Instagram posts'} yet.
          </p>
        ) : (
          <ul
            // Scroll padding keeps the focus ring from eating the strip's left padding when Base UI
            // focuses the first card on open.
            className='no-scrollbar border-border flex scroll-pl-5 snap-x snap-mandatory gap-3 overflow-x-auto border-t px-5 py-4'
            aria-label={`Available ${noun}s`}
          >
            {items.map((item) => {
              const active = item.id === selectedId

              return (
                <li key={item.id} className='w-[132px] shrink-0 snap-start'>
                  <button
                    type='button'
                    aria-pressed={active}
                    onClick={() => setSelectedId(item.id)}
                    className='focus-visible:ring-ring group flex w-full flex-col gap-2 rounded-lg text-left focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none'
                  >
                    <span className='relative block'>
                      {item.imageUrl ? (
                        <img
                          src={item.imageUrl}
                          alt=''
                          className={cn(
                            'aspect-[4/5] w-full rounded-lg object-cover transition-opacity',
                            active ? 'ring-primary ring-2' : 'group-hover:opacity-90'
                          )}
                        />
                      ) : (
                        <span className='bg-muted block aspect-[4/5] w-full rounded-lg' />
                      )}

                      {active ? (
                        <span className='bg-primary text-primary-foreground absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full'>
                          <CheckIcon aria-hidden='true' className='size-3' weight='bold' />
                        </span>
                      ) : null}
                    </span>

                    <span className='flex flex-col gap-0.5'>
                      <span className='text-foreground line-clamp-2 text-xs leading-4 font-medium'>{item.title}</span>
                      <span className='text-muted-foreground line-clamp-2 text-[11px] leading-4'>{item.meta}</span>
                    </span>
                  </button>
                </li>
              )
            })}
          </ul>
        )}

        <div className='border-border flex items-center justify-between border-t px-5 py-3'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onBack}>
            Prev
          </Button>

          <div className='flex items-center gap-2'>
            <Button
              type='button'
              variant='ghost'
              size='sm'
              className='h-8 px-2 text-sm'
              onClick={() => onConfirm(null)}
            >
              Start from scratch
            </Button>

            <Button
              type='button'
              size='sm'
              className='h-8 px-3 text-sm font-semibold'
              disabled={!selectedId}
              onClick={() => selectedId && onConfirm({ kind, id: selectedId })}
            >
              Next
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreatePickDialog

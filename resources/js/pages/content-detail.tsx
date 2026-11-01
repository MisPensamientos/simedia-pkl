import { useMemo } from 'react'

import { Link, usePage } from '@inertiajs/react'
import { ArrowLeftIcon, FileTextIcon } from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import ContentDetail from '@/components/simedia/publication/ContentDetail'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, findPublicationRow } from '@/lib/publication-grid'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/publication'
import { MOCK_ACCOUNTS } from '@/mock/wizard'

/**
 * Content detail page.
 *
 * The route carries only an id, so the row is resolved from the same sample grid the Publication
 * page builds; the grid is built once and an unknown id falls back to an empty state.
 */
const ContentDetailPage = () => {
  const { id } = usePage<{ id: number }>().props
  const grid = useMemo(() => buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS), [])
  const row = findPublicationRow(grid, String(id))

  const backLink = (
    <Link href='/simedia/publication' className='text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm'>
      <ArrowLeftIcon aria-hidden='true' className='size-4' />
      Back to publication
    </Link>
  )

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        {backLink}

        {row ? (
          <>
            {/* Screen readers get the post's name; the panel already shows the handle in view. */}
            <h1 className='sr-only'>{row.content.title}</h1>
            <ContentDetail content={row.content} publication={row.publication} />
          </>
        ) : (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<FileTextIcon aria-hidden='true' className='size-5' />}
              title='Content not found'
              description='This post may have been deleted.'
              action={
                <Button
                  variant='outline'
                  nativeButton={false}
                  render={<Link href='/simedia/publication' />}
                >
                  Back to publication
                </Button>
              }
            />
          </div>
        )}
      </div>
    </AppLayout>
  )
}

export default ContentDetailPage

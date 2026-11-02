import { SimediaPageHeader } from '@/components/simedia/SimediaUi'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import DraftStrip from '@/components/simedia/content/DraftStrip'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, STATE_LABEL } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/content'
import { MOCK_ACCOUNTS } from '@/mock/wizard'

/**
 * Publication page.
 *
 * Drafts come first because they are the work still in hand; published posts follow in a bento whose
 * largest tile is the newest. Both bands read the same sample rows until the API is connected.
 */
const Publication = () => {
  const grid = buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Publication'
          description='Drafts waiting to go out, and the posts already live.'
        />
        <DraftStrip contents={grid.drafts} onOpen={() => undefined} />
        <ContentGrid
          rows={grid.published.map((row) => ({
            id: row.content.id,
            title: row.content.title,
            imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
            stateLabel: STATE_LABEL[row.publication.state],
            time: relativeTime(row.publication.updated_at ?? row.content.updated_at ?? ''),
            meta: row.account?.handle ?? 'Unassigned'
          }))}
          visibleCount={grid.published.length}
          onOpen={() => undefined}
        />
      </div>
    </AppLayout>
  )
}

export default Publication

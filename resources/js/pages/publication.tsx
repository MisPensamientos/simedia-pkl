import { SimediaPageHeader } from '@/components/simedia/SimediaUi'
import DraftStrip from '@/components/simedia/publication/DraftStrip'
import PublicationBento from '@/components/simedia/publication/PublicationBento'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid } from '@/lib/publication-grid'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/publication'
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
        <DraftStrip contents={grid.drafts} />
        <PublicationBento rows={grid.published} />
      </div>
    </AppLayout>
  )
}

export default Publication

import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import AppLayout from '@/layouts/AppLayout'

const Publication = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title='Publication'
        description='Scheduled and published posts, with their current status.'
      />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon className='size-5' />}
          title='Nothing scheduled or published'
          description='Posts you schedule will appear here in the queue, and finished posts move to history.'
        />
      </div>
    </div>
  </AppLayout>
)

export default Publication

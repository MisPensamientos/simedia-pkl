import { ChartBarIcon } from '@phosphor-icons/react'

import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import AppLayout from '@/layouts/AppLayout'

const Analytics = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title='Analytics'
        description='How your published Instagram posts performed over a chosen period.'
      />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<ChartBarIcon className='size-5' />}
          title='No metrics yet'
          description='Metrics appear after you publish a post through a connected account. Nothing is estimated or filled in.'
        />
      </div>
    </div>
  </AppLayout>
)

export default Analytics

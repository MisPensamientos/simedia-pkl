import AppLayout from '@/layouts/AppLayout'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { HouseIcon } from '@phosphor-icons/react'
import { Link } from '@inertiajs/react'

const Dashboard = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title='Dashboard'
        description='A summary of your content, publishing activity, and latest posts.'
        actions={
          <Button render={<Link href='/simedia/content/create' />}>Create content</Button>
        }
      />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<HouseIcon className='size-5' />}
          title='Nothing to summarize yet'
          description='Once you create and publish content, your summary cards and activity chart will appear here.'
          action={
            <Button variant='outline' render={<Link href='/simedia/content/create' />}>
              Create your first post
            </Button>
          }
        />
      </div>
    </div>
  </AppLayout>
)

export default Dashboard

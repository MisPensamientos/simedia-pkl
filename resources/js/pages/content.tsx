import { Link } from '@inertiajs/react'
import { FileTextIcon } from '@phosphor-icons/react'

import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'

const Content = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title='Content'
        description='Every draft, scheduled, and published post in one list.'
        actions={<Button render={<Link href='/simedia/content/create' />}>Create content</Button>}
      />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<FileTextIcon className='size-5' />}
          title='No content yet'
          description='Drafts you create will be listed here with their status so you can pick up where you left off.'
          action={
            <Button variant='outline' render={<Link href='/simedia/content/create' />}>
              Create content
            </Button>
          }
        />
      </div>
    </div>
  </AppLayout>
)

export default Content

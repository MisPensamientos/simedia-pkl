import { FilePlusIcon } from '@phosphor-icons/react'

import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import AppLayout from '@/layouts/AppLayout'

const Create = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader title='Create' description='Turn an idea or a news item into a new post.' />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<FilePlusIcon className='size-5' />}
          title='The wizard is not available yet'
          description='The content wizard will open here once it is built. Until then, this page stays empty rather than showing a form that cannot save.'
        />
      </div>
    </div>
  </AppLayout>
)

export default Create

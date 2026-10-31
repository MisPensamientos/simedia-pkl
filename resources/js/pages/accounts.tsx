import { UsersThreeIcon } from '@phosphor-icons/react'

import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'

const Accounts = () => (
  <AppLayout>
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title='Accounts'
        description='Connect the social accounts you publish from and check their status.'
        actions={<Button disabled>Connect account</Button>}
      />

      <div className='border-border rounded-lg border border-dashed'>
        <SimediaEmptyState
          icon={<UsersThreeIcon className='size-5' />}
          title='No accounts connected'
          description='Connecting an Instagram account is not available yet. This page will show each account and its status once it is.'
        />
      </div>
    </div>
  </AppLayout>
)

export default Accounts

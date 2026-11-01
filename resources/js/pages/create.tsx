import { useState } from 'react'

import { Link } from '@inertiajs/react'
import { ArrowLeftIcon } from '@phosphor-icons/react'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import { buildSavePayload } from '@/lib/wizard'
import { MOCK_ACCOUNTS, MOCK_NEWS, MOCK_TEMPLATES } from '@/mock/wizard'
import type { InstagramAccount } from '@/types/narvia-types'

type Stage = 'mode' | 'account' | 'wizard'

/**
 * Create page.
 *
 * Three stages in order — mode, account, then the wizard — so the operator names what they are
 * making and where it goes before writing anything. Each stage is its own dialog; the wizard is
 * unchanged once it opens.
 */
const CreatePage = () => {
  const [stage, setStage] = useState<Stage>('mode')
  const [account, setAccount] = useState<InstagramAccount | null>(null)

  const leave = () => {
    window.history.back()
  }

  return (
    <main className='bg-muted/40 flex min-h-svh flex-col px-4 py-6'>
      <div className='mx-auto mb-4 flex w-full max-w-4xl items-center gap-2'>
        <Link href='/simedia/content' className='text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm'>
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
          Back to content
        </Link>
      </div>

      <div className='flex flex-1 items-start justify-center'>
        {stage === 'mode' && (
          <CreateModeDialog
            onSelect={(mode: CreateMode) => {
              // News and social reuse the same flow once their source picker exists.
              if (mode === 'manual') {
                setStage('account')
              }
            }}
            onClose={leave}
          />
        )}

        {stage === 'account' && (
          <CreateAccountDialog
            accounts={MOCK_ACCOUNTS}
            onBack={() => setStage('mode')}
            onClose={leave}
            onConfirm={(selected) => {
              setAccount(selected)
              setStage('wizard')
            }}
          />
        )}

        {stage === 'wizard' && (
          <CreateWizard
            accounts={MOCK_ACCOUNTS}
            account={account}
            templates={MOCK_TEMPLATES}
            news={MOCK_NEWS}
            onClose={leave}
            onSave={(draft) => {
              const payload = buildSavePayload(draft, null)

              // Sample stage: the payload is the contract, not yet a request.
              console.info('draft payload', payload)
            }}
          />
        )}
      </div>
    </main>
  )
}

export default CreatePage

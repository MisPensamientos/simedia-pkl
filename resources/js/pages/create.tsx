import { useState } from 'react'

import { Link } from '@inertiajs/react'
import { ArrowLeftIcon } from '@phosphor-icons/react'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreatePickDialog from '@/components/simedia/create/CreatePickDialog'
import CreateSourceDialog, { type ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'
import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import { buildSavePayload, draftSeedForReference } from '@/lib/wizard'
import { MOCK_ACCOUNTS, MOCK_INSTAGRAM_POSTS, MOCK_NEWS, MOCK_TEMPLATES } from '@/mock/wizard'
import type { InstagramAccount } from '@/types/narvia-types'
import type { WizardReference } from '@/types/wizard'

type Stage = 'account' | 'mode' | 'source' | 'pick' | 'wizard'

/**
 * Create page.
 *
 * The account comes first, then the mode: the operator names where the post goes before deciding
 * how it is made. A generated draft asks for a reference — a source, then the item itself — before
 * the wizard opens; a manual draft goes straight there.
 */
const CreatePage = () => {
  const [stage, setStage] = useState<Stage>('account')
  const [account, setAccount] = useState<InstagramAccount | null>(null)
  const [kind, setKind] = useState<ReferenceKind>('news')
  const [reference, setReference] = useState<WizardReference>(null)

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
        {stage === 'account' && (
          <CreateAccountDialog
            accounts={MOCK_ACCOUNTS}
            onBack={leave}
            onClose={leave}
            onConfirm={(selected) => {
              setAccount(selected)
              setStage('mode')
            }}
          />
        )}

        {stage === 'mode' && (
          <CreateModeDialog
            onSelect={(mode: CreateMode) => {
              setReference(null)
              setStage(mode === 'ai' ? 'source' : 'wizard')
            }}
            onClose={leave}
          />
        )}

        {stage === 'source' && (
          <CreateSourceDialog
            onSelect={(selected) => {
              setKind(selected)
              setStage('pick')
            }}
            onBack={() => setStage('mode')}
            onClose={leave}
          />
        )}

        {stage === 'pick' && (
          <CreatePickDialog
            kind={kind}
            news={MOCK_NEWS}
            posts={MOCK_INSTAGRAM_POSTS}
            onConfirm={(selected) => {
              setReference(selected)
              setStage('wizard')
            }}
            onBack={() => setStage('source')}
            onClose={leave}
          />
        )}

        {stage === 'wizard' && (
          <CreateWizard
            accounts={MOCK_ACCOUNTS}
            account={account}
            initialDraft={draftSeedForReference(reference, MOCK_NEWS, MOCK_INSTAGRAM_POSTS)}
            templates={MOCK_TEMPLATES}
            news={MOCK_NEWS}
            onClose={leave}
            onBack={() => setStage(reference ? 'pick' : 'mode')}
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

import { Link } from '@inertiajs/react'
import { ArrowLeftIcon } from '@phosphor-icons/react'

import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import { MOCK_ACCOUNTS, MOCK_NEWS, MOCK_TEMPLATES } from '@/mock/wizard'
import { buildSavePayload } from '@/lib/wizard'

/**
 * Create page.
 *
 * The wizard is the whole page: it owns its dialog, so the route exists to give the flow an address
 * that can be linked and revisited. Data comes from the sample set in this stage; saving a draft
 * reports the payload it would send, which is the contract the Content module will accept later.
 */
const CreatePage = () => {
  return (
    <main className='bg-muted/40 flex min-h-svh flex-col px-4 py-6'>
      <div className='mx-auto mb-4 flex w-full max-w-4xl items-center gap-2'>
        <Link href='/simedia/content' className='text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm'>
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
          Back to content
        </Link>
      </div>

      <div className='flex flex-1 items-start justify-center'>
        <CreateWizard
          accounts={MOCK_ACCOUNTS}
          templates={MOCK_TEMPLATES}
          news={MOCK_NEWS}
          onClose={() => {
            window.history.back()
          }}
          onSave={(draft) => {
            const payload = buildSavePayload(draft, null)

            // Sample stage: the payload is the contract, not yet a request.
            console.info('draft payload', payload)
          }}
        />
      </div>
    </main>
  )
}

export default CreatePage

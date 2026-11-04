import { useMemo, useState } from 'react'

import { Link, router, usePage } from '@inertiajs/react'
import { ArrowLeftIcon } from '@phosphor-icons/react'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateAiProcessDialog from '@/components/simedia/create/CreateAiProcessDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreatePickDialog from '@/components/simedia/create/CreatePickDialog'
import CreateSourceDialog, { type ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'
import CreateWizard from '@/components/simedia/wizard/CreateWizard'
import { buildSavePayload, draftSeedForReference } from '@/lib/wizard'
import { MOCK_INSTAGRAM_POSTS, MOCK_TEMPLATES, aiSeedForReference } from '@/mock/wizard'
import type { InstagramAccount, NewsItem } from '@/types/narvia-types'
import type { WizardDraft, WizardReference } from '@/types/wizard'

type CreatePageProps = {
  accounts: InstagramAccount[]
  news: NewsItem[]
}

type Stage = 'account' | 'mode' | 'source' | 'pick' | 'ai-process' | 'wizard'

/**
 * Create page.
 *
 * The account comes first, then the mode: the operator names where the post goes before deciding
 * how it is made. A generated draft asks for a source and a slide count, runs the generation, then
 * opens the wizard on Media. A manual draft goes straight to the wizard.
 */
const CreatePage = () => {
  const { accounts, news } = usePage<CreatePageProps>().props
  // Editing an existing draft: the Content page stashed it under this id and sent the operator here
  // with `?draft=<id>`. Read once, so a later visit that only changes state does not re-seed.
  const editId = useMemo(() => new URLSearchParams(window.location.search).get('draft'), [])
  const [initialDraft] = useState<Partial<WizardDraft> | null>(() => {
    if (!editId) {
      return null
    }

    try {
      const raw = sessionStorage.getItem(`simedia:edit-draft:${editId}`)

      return raw ? (JSON.parse(raw) as Partial<WizardDraft>) : null
    } catch {
      return null
    }
  })

  const [stage, setStage] = useState<Stage>(initialDraft ? 'wizard' : 'account')
  const [account, setAccount] = useState<InstagramAccount | null>(() => {
    if (!initialDraft) {
      return null
    }

    return accounts.find((entry) => entry.handle === initialDraft.accountName) ?? accounts[0] ?? null
  })
  const [kind, setKind] = useState<ReferenceKind>('news')
  const [reference, setReference] = useState<WizardReference>(null)
  const [slideCount, setSlideCount] = useState(1)
  const [scope, setScope] = useState<'national' | 'local'>('national')
  const [generated, setGenerated] = useState<Partial<WizardDraft> | null>(initialDraft)

  const leave = () => {
    window.history.back()
  }

  const sourceTitle =
    (reference?.kind === 'news'
      ? news.find((item) => String(item.id) === reference.id)?.title
      : MOCK_INSTAGRAM_POSTS.find((post) => post.id === reference?.id)?.headline) ?? ''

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
            accounts={accounts}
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
              setScope('national')
              setGenerated(null)
              setStage(mode === 'ai' ? 'source' : 'wizard')
            }}
            onClose={leave}
          />
        )}

        {stage === 'source' && (
          <CreateSourceDialog
            onSelect={(selected, count, nextScope) => {
              setKind(selected)
              setSlideCount(count)
              setScope(nextScope)
              setStage('pick')
            }}
            onBack={() => setStage('mode')}
            onClose={leave}
          />
        )}

        {stage === 'pick' && (
          <CreatePickDialog
            kind={kind}
            scope={scope}
            news={news}
            posts={MOCK_INSTAGRAM_POSTS}
            onConfirm={(selected) => {
              setReference(selected)

              if (!selected) {
                setGenerated(null)
                setStage('wizard')

                return
              }

              setStage('ai-process')
            }}
            onBack={() => setStage('source')}
            onClose={leave}
          />
        )}

        {stage === 'ai-process' && (
          <CreateAiProcessDialog
            sourceTitle={sourceTitle}
            onDone={() => {
              setGenerated(aiSeedForReference(reference, news, MOCK_INSTAGRAM_POSTS, slideCount))
              setStage('wizard')
            }}
            onCancel={() => setStage('pick')}
          />
        )}

        {stage === 'wizard' && (
          <CreateWizard
            accounts={accounts}
            account={account}
            initialDraft={generated ?? draftSeedForReference(reference, news, MOCK_INSTAGRAM_POSTS)}
            // An edited draft already has its pictures, so it opens on Detail and can step back to
            // Media; a fresh draft starts wherever its seed puts it.
            startAt={generated ? (initialDraft ? 1 : 0) : undefined}
            templates={MOCK_TEMPLATES}
            news={news}
            onClose={leave}
            onBack={() => setStage(reference ? 'pick' : 'mode')}
            onSave={(draft) => {
              const payload = buildSavePayload(draft, null)

              // The wizard knows which account it publishes to; the payload builder does not carry
              // targets, so the destination is attached here. Scheduling is not wired yet, so the
              // action is recorded as a draft regardless of which button was pressed.
              router.post(
                '/api/v1/contents',
                {
                  ...payload,
                  targets: account
                    ? [{ account_id: Number(account.id), template_id: draft.templateId }]
                    : []
                },
                { onSuccess: leave }
              )
            }}
          />
        )}
      </div>
    </main>
  )
}

export default CreatePage

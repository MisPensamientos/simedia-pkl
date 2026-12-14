import { useState } from 'react'

import { router } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import AccountLocationStep from '@/components/simedia/accounts/AccountLocationStep'
import AccountTemplateStep from '@/components/simedia/accounts/AccountTemplateStep'
import WizardTopBar from '@/components/simedia/wizard/WizardTopBar'
import { PICKABLE_TEMPLATES } from '@/configs/templates'
import type { NarviaTemplate } from '@/types/narvia-types'
import { cn } from '@/lib/utils'
import type { AccountRow } from '@/lib/accounts'
import type { Province } from '@/types/narvia-types'

const STEPS = ['Location', 'Template'] as const

type SetupStep = 0 | 1

/**
 * The two answers an account needs before it can publish: where it publishes from, and what its
 * posts look like.
 *
 * It cannot be dismissed. An account without a province and a template shows an empty Location
 * column and silently publishes with a default design, so the wizard is the condition for the
 * account being usable, not an optional dialog. Closing the tab is safe: it opens again on the next
 * visit, because the trigger is the stored row and not a flag.
 *
 * Width follows the step, the same way the Create flow does: the province list needs a comfortable
 * column, and the template cards need room for three canvases side by side.
 */
export const AccountSetupWizard = ({
  account,
  provinces,
  templates = [],
  initialStep = 0,
  onCancel,
  onSave
}: {
  account: AccountRow
  provinces: Province[]
  templates?: NarviaTemplate[]
  initialStep?: SetupStep
  onCancel?: () => void
  onSave: (setup: { location: string; template_id: string }) => Promise<void>
}) => {
  const { t, tText } = useLocale()
  const availableTemplates = templates.length > 0 ? templates : PICKABLE_TEMPLATES
  const [step, setStep] = useState<SetupStep>(initialStep)
  const [location, setLocation] = useState<string | null>(account.location || null)
  // The stored id may be the compatibility alias, which is not one of the cards on screen; starting
  // there would leave Save enabled for a template the operator never saw chosen.
  const [templateId, setTemplateId] = useState<string | null>(
    templates.length > 0
      ? (templates.find((template) => template.id === account.templateId)?.id ?? null)
      : (PICKABLE_TEMPLATES.find((template) => template.id === account.templateId)?.id ?? null)
  )
  const [saving, setSaving] = useState(false)

  const ready = step === 0 ? location !== null : templateId !== null

  const next = async () => {
    if (!ready) {
      return
    }

    if (step === 0) {
      setStep(1)

      return
    }

    if (location === null || templateId === null) {
      return
    }

    setSaving(true)

    try {
      await onSave({ location, template_id: templateId })
    } finally {
      setSaving(false)
    }
  }

  const openCustomTemplateCreator = () => {
    onCancel?.()
    router.visit('/simedia/templates?create=manual')
  }

  return (
    <Dialog open disablePointerDismissal={onCancel === undefined} onOpenChange={(open) => { if (!open) onCancel?.() }}>
      <DialogContent
        showCloseButton={onCancel !== undefined}
        className={cn(
          'flex h-[min(52rem,calc(100dvh-2rem))] max-h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)]! flex-col gap-0 overflow-hidden rounded-xl p-0',
          step === 0 ? 'w-[510px]!' : 'w-[770px]!'
        )}
      >
        <DialogTitle className='sr-only'>{t('Finish setting up {handle}', { handle: account.handle })}</DialogTitle>
        <DialogDescription className='sr-only'>
          {t('Choose the province this account publishes from, then the template its posts use.')}
        </DialogDescription>

        <WizardTopBar
          title={t('Set up {handle}', { handle: account.handle })}
          onBack={step === 0 ? undefined : () => setStep(0)}
          onNext={() => void next()}
          nextLabel={step === 0 ? t('Next') : t('Save')}
          nextDisabled={!ready || saving}
          nextLoading={saving}
        >
          <ol className='flex items-center gap-2' aria-label={t('Account setup steps')}>
            {STEPS.map((label, index) => (
              <li key={label} className='flex items-center gap-2'>
                <span
                  aria-current={index === step ? 'step' : undefined}
                  className={cn(
                    'flex size-6 items-center justify-center rounded-full border text-xs font-medium',
                    index === step && 'border-primary bg-primary text-primary-foreground',
                    index !== step && 'border-border text-muted-foreground'
                  )}
                >
                  {index + 1}
                </span>
                <span
                  className={cn(
                    'text-xs',
                    index === step ? 'text-foreground font-medium' : 'text-muted-foreground'
                  )}
                >
                  {tText(label)}
                </span>
                {index < STEPS.length - 1 ? <span aria-hidden='true' className='bg-border h-px w-4' /> : null}
              </li>
            ))}
          </ol>
        </WizardTopBar>

        {step === 0 ? (
          <AccountLocationStep provinces={provinces} value={location} onChange={setLocation} />
        ) : (
          <AccountTemplateStep
            templates={availableTemplates}
            handle={account.handle}
            value={templateId}
            onChange={setTemplateId}
            onCreateCustomTemplate={openCustomTemplateCreator}
          />
        )}
      </DialogContent>
    </Dialog>
  )
}

export default AccountSetupWizard

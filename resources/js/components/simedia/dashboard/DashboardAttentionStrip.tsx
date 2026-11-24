import { WarningIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'

/**
 * The one thing the Dashboard says that no other page says: a publication is stuck.
 *
 * The Product Owner chose to render nothing when nothing is wrong, so a quiet day costs no space —
 * which also means the KPI row moves up. The strip takes no action: the Content page has no status
 * filter yet, and a link that lands on an unfiltered grid is a dead end.
 */
export const DashboardAttentionStrip = ({ count }: { count: number }) => {
  const { t } = useLocale()
  if (count === 0) {
    return null
  }

  return (
    <Alert variant='destructive'>
      <WarningIcon />

      <AlertTitle>
        {count === 1 ? t('1 publication needs attention') : t('{count} publications need attention', { count })}
      </AlertTitle>

      <AlertDescription>
        {t('A publication failed and stays here until it is retried. Review it on the Content page.')}
      </AlertDescription>
    </Alert>
  )
}

export default DashboardAttentionStrip

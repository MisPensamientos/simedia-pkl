import { useLocale } from '@/components/LocaleProvider'
import { Badge } from '@/components/ui/badge'
import { platforms } from '@/configs/platforms'

/**
 * Platform availability strip shown on Accounts when no account has been connected yet.
 *
 * Reads the single shared platform list so Instagram appears as connectable and the remaining four
 * platforms always render their explicit "Read only" text label (PRD §6, design.md §7).
 */
export const AccountPlatformsStrip = () => {
  const { t } = useLocale()

  return (
    <section aria-label={t('Supported platforms')} className='border-border bg-card flex flex-col gap-3 rounded-lg border p-4'>
      <div className='flex flex-col gap-0.5'>
        <h2 className='text-sm font-medium'>{t('Supported platforms')}</h2>
        <p className='text-muted-foreground text-xs'>
          {t('Instagram can be connected and published to now. Other platforms are shown as read-only labels.')}
        </p>
      </div>

      <ul className='flex flex-wrap gap-2'>
        {platforms.map((platform) => {
          const Icon = platform.icon

          return (
            <li
              key={platform.value}
              className='border-border bg-muted/40 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs'
            >
              <Icon aria-hidden='true' className='text-foreground size-4 shrink-0' />
              <span className='font-medium'>{platform.label}</span>
              <Badge variant={platform.readOnly ? 'outline' : 'secondary'} className='text-[11px]'>
                {platform.readOnly ? t('Read only') : t('Connectable')}
              </Badge>
            </li>
          )
        })}
      </ul>
    </section>
  )
}

export default AccountPlatformsStrip

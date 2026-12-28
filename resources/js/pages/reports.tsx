import { useState } from 'react'

import { DownloadSimpleIcon, EyeIcon, FunnelIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import { SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import AppLayout from '@/layouts/AppLayout'

type ReportKpi = {
  label: string
  value: string
}

type ReportColumn = {
  key: string
  label: string
  align?: 'left' | 'right'
}

type ReportSpec = {
  key: string
  code: string
  title: string
  subtitle: string
  relations: string
  table_count: number
  orientation: 'portrait' | 'landscape'
  kpis: ReportKpi[]
  columns: ReportColumn[]
  rows: Record<string, string | number>[]
  meta: {
    period: string
    account: string
    printed_at: string
    operator: string
  }
}

type AccountOption = {
  id: number
  handle: string
  status: string
}

type ReportsPageProps = {
  reports: ReportSpec[]
  accounts: AccountOption[]
  filters: {
    date_from: string
    date_to: string
    account_id: string
  }
}

const buildPdfUrl = (
  reportKey: string,
  filters: { date_from: string; date_to: string; account_id: string },
  download: boolean,
  lang: 'en' | 'id'
): string => {
  const params = new URLSearchParams()

  if (filters.date_from) {
    params.set('date_from', filters.date_from)
  }

  if (filters.date_to) {
    params.set('date_to', filters.date_to)
  }

  if (filters.account_id && filters.account_id !== 'all') {
    params.set('account_id', filters.account_id)
  }

  params.set('lang', lang)

  if (download) {
    params.set('download', '1')
  }

  const qs = params.toString()

  return `/simedia/reports/${reportKey}/pdf${qs ? `?${qs}` : ''}`
}

/** Miniature A4 paper sheet rendered inside the top preview area of each report card. */
const ReportSheetPreview = ({ report }: { report: ReportSpec }) => {
  const { t, tText } = useLocale()
  const previewCols = report.columns.slice(0, 4)
  const previewRows = report.rows.slice(0, 4)

  return (
    <div className='flex h-full w-full flex-col justify-between bg-white p-3.5 text-neutral-900 select-none'>
      <div className='flex flex-col gap-1.5'>
        <p className='text-right text-[6px] text-neutral-500'>{t('Printed: {date}', { date: report.meta.printed_at })}</p>
        <div className='flex items-center gap-2 border-b-[3px] border-double border-neutral-900 pb-1.5'>
          <img src='/images/jhonlinmagz-logo.png' alt='JhonlinMagz' className='size-7 shrink-0 rounded-xs object-cover' />
          <div className='min-w-0 flex-1 text-center pr-7'>
            <p className='truncate text-[8.5px] font-bold tracking-wide uppercase'>JHONLIN MAGAZINE (JHONLINMAGZ)</p>
            <p className='truncate text-[6.5px] text-neutral-500'>Media Korporat PT Jhonlin Group</p>
          </div>
        </div>

        <div className='text-center'>
          <p className='truncate text-[9.5px] font-bold uppercase'>{tText(report.title)}</p>
          <p className='truncate text-[7px] text-neutral-500'>
            {tText(report.meta.period)} · {tText(report.meta.account)}
          </p>
        </div>

        <div className='grid grid-cols-2 gap-1.5'>
          {report.kpis.slice(0, 4).map((kpi) => (
            <div key={kpi.label} className='border border-neutral-300 bg-neutral-50 px-1.5 py-1'>
              <p className='truncate text-[6.5px] text-neutral-500 uppercase'>{tText(kpi.label)}</p>
              <p className='truncate text-[10px] font-bold tabular-nums'>{kpi.value}</p>
            </div>
          ))}
        </div>

        <div className='overflow-hidden border border-neutral-400'>
          <table className='w-full border-collapse text-[7px]'>
            <thead>
              <tr className='bg-neutral-100 text-neutral-900'>
                {previewCols.map((col) => (
                  <th key={col.key} className='truncate border-b border-neutral-400 px-1 py-0.5 text-left font-semibold'>
                    {tText(col.label)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {previewRows.length === 0 ? (
                <tr>
                  <td colSpan={previewCols.length} className='px-1.5 py-3 text-center text-neutral-400'>
                    {t('No data rows in this period')}
                  </td>
                </tr>
              ) : (
                previewRows.map((row, idx) => (
                  <tr key={idx} className={idx % 2 === 1 ? 'bg-neutral-50' : 'bg-white'}>
                    {previewCols.map((col) => (
                      <td key={col.key} className='max-w-[70px] truncate border-t border-neutral-200 px-1 py-0.5'>
                        {String(row[col.key] ?? '—')}
                      </td>
                    ))}
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      <div className='flex items-center justify-between border-t border-neutral-200 pt-1 text-[6.5px] text-neutral-500'>
        <span className='truncate'>{t('{count} rows', { count: report.rows.length })}</span>
        <span>A4 PDF</span>
      </div>
    </div>
  )
}

const Reports = () => {
  const { locale, t, tText } = useLocale()
  const { reports, accounts, filters: initialFilters } = usePage<ReportsPageProps>().props
  const [dateFrom, setDateFrom] = useState(initialFilters.date_from)
  const [dateTo, setDateTo] = useState(initialFilters.date_to)
  const [accountId, setAccountId] = useState(initialFilters.account_id || 'all')
  const [applying, setApplying] = useState(false)

  const currentFilters = { date_from: dateFrom, date_to: dateTo, account_id: accountId }

  const applyFilters = () => {
    setApplying(true)
    router.get(
      '/simedia/reports',
      {
        ...(dateFrom ? { date_from: dateFrom } : {}),
        ...(dateTo ? { date_to: dateTo } : {}),
        ...(accountId !== 'all' ? { account_id: accountId } : {})
      },
      {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => setApplying(false)
      }
    )
  }

  const resetFilters = () => {
    setDateFrom('')
    setDateTo('')
    setAccountId('all')
    setApplying(true)
    router.get('/simedia/reports', {}, { preserveState: true, preserveScroll: true, onFinish: () => setApplying(false) })
  }

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-4'>
          <SimediaPageHeader
            title={t('Reports')}
            description={t(
              'Preview and download 5 official Jhonlin Magazine reports (Accounts, Templates, Content, Schedule, and Analytics) in A4 PDF format.'
            )}
          />
        </div>

        {/* Global Filter Bar */}
        <section className='border-border bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4'>
          <div className='flex min-w-[140px] flex-col gap-1'>
            <label htmlFor='report-date-from' className='text-muted-foreground text-xs font-medium'>
              {t('From date')}
            </label>
            <Input
              id='report-date-from'
              type='date'
              value={dateFrom}
              onChange={(e) => setDateFrom(e.target.value)}
              className='h-9'
            />
          </div>

          <div className='flex min-w-[140px] flex-col gap-1'>
            <label htmlFor='report-date-to' className='text-muted-foreground text-xs font-medium'>
              {t('To date')}
            </label>
            <Input
              id='report-date-to'
              type='date'
              value={dateTo}
              onChange={(e) => setDateTo(e.target.value)}
              className='h-9'
            />
          </div>

          <div className='flex min-w-[190px] flex-col gap-1'>
            <span className='text-muted-foreground text-xs font-medium'>{t('Instagram account')}</span>
            <Select value={accountId} onValueChange={(v) => setAccountId(v ?? 'all')}>
              <SelectTrigger className='h-9'>
                <SelectValue placeholder={t('All accounts')} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all'>{t('All accounts')}</SelectItem>
                {accounts.map((acc) => (
                  <SelectItem key={acc.id} value={String(acc.id)}>
                    {acc.handle}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className='flex items-center gap-2'>
            <Button type='button' size='sm' disabled={applying} onClick={applyFilters}>
              <FunnelIcon aria-hidden='true' />
              {applying ? t('Loading…') : t('Apply filter')}
            </Button>
            {dateFrom || dateTo || accountId !== 'all' ? (
              <Button type='button' size='sm' variant='ghost' disabled={applying} onClick={resetFilters}>
                {t('Reset')}
              </Button>
            ) : null}
          </div>
        </section>

        {/* 5 Visual Report Cards — matching /simedia/templates card grid */}
        <section className='flex flex-col gap-4'>
          <div>
            <h2 className='font-heading text-lg font-medium'>{t('Report list (PDF)')}</h2>
            <p className='text-muted-foreground text-xs'>
              {t('Select a report to open the PDF preview or download a print-ready official document.')}
            </p>
          </div>

          <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3'>
            {reports.map((report) => (
              <article key={report.key} className='border-border bg-card flex flex-col overflow-hidden rounded-xl border'>
                <div className='bg-muted relative aspect-[4/3] overflow-hidden border-b p-3'>
                  <div className='h-full w-full overflow-hidden rounded-md border border-neutral-300 shadow-xs'>
                    <ReportSheetPreview report={report} />
                  </div>
                </div>

                <div className='flex flex-1 flex-col gap-3 p-4'>
                  <div className='flex flex-col gap-0.5'>
                    <h3 className='truncate text-sm font-medium'>{tText(report.title)}</h3>
                    <p className='text-muted-foreground line-clamp-2 text-xs'>{tText(report.subtitle)}</p>
                  </div>

                  <div className='mt-auto flex items-center gap-2 pt-1'>
                    <Button
                      size='sm'
                      variant='outline'
                      render={
                        <a href={buildPdfUrl(report.key, currentFilters, false, locale)} target='_blank' rel='noreferrer'>
                          <EyeIcon aria-hidden='true' />
                          {t('Preview')}
                        </a>
                      }
                    />
                    <Button
                      size='sm'
                      className='ml-auto'
                      render={
                        <a href={buildPdfUrl(report.key, currentFilters, true, locale)} download>
                          <DownloadSimpleIcon aria-hidden='true' />
                          {t('Download PDF')}
                        </a>
                      }
                    />
                  </div>
                </div>
              </article>
            ))}
          </div>
        </section>
      </div>
    </AppLayout>
  )
}

export default Reports

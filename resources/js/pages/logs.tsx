import { useState } from 'react'

import {
  CheckCircleIcon,
  ClockIcon,
  SpinnerIcon,
  TrashIcon,
  XCircleIcon
} from '@phosphor-icons/react'
import { router, usePage, usePoll } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import { JobLogDetailDialog } from '@/components/simedia/logs/JobLogDetailDialog'
import { SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { contentRequest } from '@/lib/content-generation'
import { cn } from '@/lib/utils'
import AppLayout from '@/layouts/AppLayout'
import type { JobLogEntry, JobLogPageProps, JobLogStatus } from '@/types/logs'

const STATUS_CODE: Record<JobLogStatus, string> = {
  passed: 'PASS',
  failed: 'FAIL',
  running: 'RUN',
  queued: 'WAIT'
}

const statusTone = (status: JobLogStatus): string =>
  status === 'passed'
    ? 'text-brand'
    : status === 'failed'
      ? 'text-destructive'
      : status === 'running'
        ? 'text-foreground'
        : 'text-muted-foreground'

const StatusIcon = ({ status }: { status: JobLogStatus }) => {
  if (status === 'passed') {
    return <CheckCircleIcon aria-hidden='true' className='size-3' weight='bold' />
  }

  if (status === 'failed') {
    return <XCircleIcon aria-hidden='true' className='size-3' weight='bold' />
  }

  if (status === 'running') {
    return <SpinnerIcon aria-hidden='true' className='size-3 animate-spin' />
  }

  return <ClockIcon aria-hidden='true' className='size-3' />
}

const clock = (value: string | null): string => {
  if (value === null) {
    return '--:--:--'
  }

  return new Date(value).toLocaleTimeString([], { hour12: false })
}

const duration = (milliseconds: number | null): string => (milliseconds === null ? '---' : `${milliseconds}ms`)

const Logs = () => {
  const { t, tText } = useLocale()
  const { logs, filters, jobOptions } = usePage<JobLogPageProps>().props
  const [selected, setSelected] = useState<JobLogEntry | null>(null)
  const [loading, setLoading] = useState(false)
  const [clearing, setClearing] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const { polling } = usePoll(
    2000,
    {
      only: ['logs', 'jobOptions'],
      onError: () => setError('The live logs could not be refreshed.')
    },
    { keepAlive: false }
  )

  const visit = (status: string, job: string) => {
    const query: Record<string, string> = {}

    if (status !== 'all') {
      query.status = status
    }

    if (job !== 'all') {
      query.job = job
    }

    router.get('/simedia/logs', query, {
      preserveScroll: true,
      preserveState: true,
      replace: true,
      onStart: () => {
        setLoading(true)
        setError(null)
      },
      onFinish: () => setLoading(false),
      onError: () => setError('The logs could not be loaded.')
    })
  }

  const clear = async () => {
    setClearing(true)
    setError(null)

    try {
      await contentRequest<{ data: { deleted: number } }>('DELETE', '/api/v1/job-logs')
      setSelected(null)
      router.reload({ only: ['logs', 'jobOptions'] })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The logs could not be cleared.')
    } finally {
      setClearing(false)
    }
  }

  const status = filters.status ?? 'all'
  const job = filters.job ?? 'all'
  const active = polling && !loading

  return (
    <AppLayout>
      <div className='flex flex-col gap-5'>
        <SimediaPageHeader
          title={t('Logs')}
          description={t('Live background job console with pass/fail status, HTTP code, and the error that stopped a job.')}
        />

        <section className='border-border bg-card flex flex-col overflow-hidden rounded-xl border'>
          <div className='border-border grid grid-cols-2 gap-2 border-b p-3 sm:flex sm:flex-wrap sm:items-center'>
            <Select value={status} onValueChange={(value) => visit(value ?? 'all', job)}>
              <SelectTrigger size='sm' className='w-full sm:w-36' aria-label='Filter by status'>
                <SelectValue>{status === 'all' ? t('All statuses') : tText(status)}</SelectValue>
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all'>{t('All statuses')}</SelectItem>
                <SelectItem value='passed'>Passed</SelectItem>
                <SelectItem value='failed'>Failed</SelectItem>
                <SelectItem value='running'>Running</SelectItem>
                <SelectItem value='queued'>Queued</SelectItem>
              </SelectContent>
            </Select>

            <Select value={job} onValueChange={(value) => visit(status, value ?? 'all')}>
              <SelectTrigger size='sm' className='w-full sm:w-48' aria-label='Filter by job'>
                <SelectValue>{job === 'all' ? t('All jobs') : job}</SelectValue>
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all'>{t('All jobs')}</SelectItem>
                {jobOptions.map((option) => (
                  <SelectItem key={option} value={option}>
                    {option}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>

            <div className='col-span-2 flex items-center justify-between gap-2 sm:ml-auto sm:justify-end'>
              <span className='text-muted-foreground inline-flex items-center gap-1.5 text-xs'>
                <span className={cn('relative flex size-2', active && 'animate-pulse')}>
                  <span className={cn('absolute inline-flex size-full rounded-full', active ? 'bg-brand' : 'bg-muted-foreground')} />
                </span>
                {t('Live')}
              </span>

              <Button
                type='button'
                variant='outline'
                size='sm'
                className='h-11 sm:h-8'
                onClick={() => void clear()}
                disabled={clearing || logs.length === 0}
              >
                <TrashIcon aria-hidden='true' />
                {clearing ? t('Clearing…') : t('Clear')}
              </Button>
            </div>
          </div>

          {error !== null ? (
            <p role='alert' className='border-destructive/40 bg-destructive/10 text-destructive m-3 rounded-md border px-3 py-2 text-xs'>
              {error}
            </p>
          ) : null}

          <ScrollArea className='bg-background/95 h-[calc(100svh-15rem)] min-h-[420px]'>
            <div className='p-3 font-mono text-xs leading-6'>
              {loading ? (
                <div aria-label='Loading console logs' className='flex flex-col gap-2'>
                  {Array.from({ length: 8 }, (_, index) => (
                    <Skeleton key={index} className='h-5 w-full' />
                  ))}
                </div>
              ) : logs.length === 0 ? (
                <p className='text-muted-foreground py-8 text-center'>{t('Waiting for job logs…')}</p>
              ) : (
                logs.map((entry) => (
                  <button
                    key={entry.id}
                    type='button'
                    onClick={() => setSelected(entry)}
                    className='hover:bg-muted/60 flex w-full flex-col gap-1 rounded-sm border-0 px-2 py-1 text-left'
                  >
                    <span className='flex min-w-0 flex-wrap items-center gap-2'>
                      <span className='text-muted-foreground shrink-0' suppressHydrationWarning>
                        [{clock(entry.created_at)}]
                      </span>
                      <span className={cn('inline-flex shrink-0 items-center gap-1 font-semibold', statusTone(entry.status))}>
                        <StatusIcon status={entry.status} />
                        {STATUS_CODE[entry.status]}
                      </span>
                      <span className={cn('shrink-0', entry.http_status !== null && entry.http_status >= 400 ? 'text-destructive' : 'text-muted-foreground')}>
                        {entry.http_status ?? '---'}
                      </span>
                      <span className='text-foreground truncate'>{entry.job_label}</span>
                      <span className='text-muted-foreground truncate'>{entry.subject_label ?? entry.job_class}</span>
                      <span className='text-muted-foreground shrink-0'>{duration(entry.duration_ms)}</span>
                      <span className='text-muted-foreground shrink-0'>#{entry.attempts}</span>
                    </span>
                    {entry.error_message !== null ? (
                      <span className='text-destructive max-w-full break-words whitespace-pre-wrap pl-4'>
                        └─ {entry.error_message}
                      </span>
                    ) : null}
                  </button>
                ))
              )}
            </div>
          </ScrollArea>
        </section>

        {selected !== null ? <JobLogDetailDialog log={selected} onClose={() => setSelected(null)} /> : null}
      </div>
    </AppLayout>
  )
}

export default Logs

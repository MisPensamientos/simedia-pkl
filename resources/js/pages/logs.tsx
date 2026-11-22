import { useState } from 'react'

import {
  ArrowsClockwiseIcon,
  CheckCircleIcon,
  ClockIcon,
  SpinnerIcon,
  TerminalWindowIcon,
  XCircleIcon
} from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'

import { JobLogDetailDialog } from '@/components/simedia/logs/JobLogDetailDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import AppLayout from '@/layouts/AppLayout'
import type { JobLogEntry, JobLogPageProps, JobLogStatus } from '@/types/logs'

const STATUS_LABEL: Record<JobLogStatus, string> = {
  queued: 'Queued',
  running: 'Running',
  passed: 'Passed',
  failed: 'Failed'
}

const statusClass = (status: JobLogStatus): string =>
  status === 'passed'
    ? 'bg-brand text-brand-foreground'
    : status === 'failed'
      ? 'bg-destructive text-destructive-foreground'
      : 'bg-muted text-muted-foreground'

const StatusIcon = ({ status }: { status: JobLogStatus }) => {
  if (status === 'passed') {
    return <CheckCircleIcon aria-hidden='true' className='size-3.5' weight='bold' />
  }

  if (status === 'failed') {
    return <XCircleIcon aria-hidden='true' className='size-3.5' weight='bold' />
  }

  if (status === 'running') {
    return <SpinnerIcon aria-hidden='true' className='size-3.5 animate-spin' />
  }

  return <ClockIcon aria-hidden='true' className='size-3.5' />
}

const formatDuration = (milliseconds: number | null): string => {
  if (milliseconds === null) {
    return '—'
  }

  return milliseconds < 1000 ? `${milliseconds} ms` : `${(milliseconds / 1000).toFixed(1)} s`
}

const Kpi = ({ label, value, icon }: { label: string; value: number; icon: React.ReactNode }) => (
  <div className='border-border bg-card flex items-center justify-between gap-3 rounded-xl border p-4'>
    <div className='flex flex-col gap-1'>
      <span className='text-muted-foreground text-xs font-medium'>{label}</span>
      <span className='font-mono text-2xl font-semibold tabular-nums'>{value}</span>
    </div>
    <span className='bg-muted text-muted-foreground flex size-9 items-center justify-center rounded-full'>{icon}</span>
  </div>
)

const Logs = () => {
  const { logs, stats, filters, jobOptions } = usePage<JobLogPageProps>().props
  const [selected, setSelected] = useState<JobLogEntry | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)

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

  const refresh = () => {
    router.reload({
      only: ['logs', 'stats', 'jobOptions'],
      onStart: () => {
        setLoading(true)
        setError(null)
      },
      onFinish: () => setLoading(false),
      onError: () => setError('The logs could not be loaded.')
    })
  }

  const status = filters.status ?? 'all'
  const job = filters.job ?? 'all'
  const meta = logs.meta

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Logs'
          description='Monitor queued, running, passed, and failed background jobs, including the HTTP status code that caused a failure.'
        />

        <div className='flex flex-wrap items-center justify-between gap-3'>
          <div className='grid flex-1 grid-cols-2 gap-3 sm:grid-cols-4'>
            <Kpi label='Total' value={stats.total} icon={<TerminalWindowIcon aria-hidden='true' className='size-4' />} />
            <Kpi label='Passed' value={stats.passed} icon={<CheckCircleIcon aria-hidden='true' className='size-4' />} />
            <Kpi label='Failed' value={stats.failed} icon={<XCircleIcon aria-hidden='true' className='size-4' />} />
            <Kpi label='Running' value={stats.running} icon={<SpinnerIcon aria-hidden='true' className='size-4' />} />
          </div>
          <Button type='button' variant='outline' size='sm' onClick={refresh} disabled={loading}>
            <ArrowsClockwiseIcon aria-hidden='true' className={cn(loading && 'animate-spin')} />
            Refresh
          </Button>
        </div>

        <div className='flex flex-wrap items-center gap-3'>
          <Select value={status} onValueChange={(value) => visit(value ?? 'all', job)}>
            <SelectTrigger className='w-40' aria-label='Filter by status'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>All statuses</SelectItem>
              <SelectItem value='passed'>Passed</SelectItem>
              <SelectItem value='failed'>Failed</SelectItem>
              <SelectItem value='running'>Running</SelectItem>
              <SelectItem value='queued'>Queued</SelectItem>
            </SelectContent>
          </Select>

          <Select value={job} onValueChange={(value) => visit(status, value ?? 'all')}>
            <SelectTrigger className='w-52' aria-label='Filter by job'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>All jobs</SelectItem>
              {jobOptions.map((option) => (
                <SelectItem key={option} value={option}>
                  {option}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        {error !== null ? (
          <p role='alert' className='border-destructive/40 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm'>
            {error}
          </p>
        ) : null}

        {loading ? (
          <div className='flex flex-col gap-2' aria-label='Loading job logs'>
            {Array.from({ length: 6 }, (_, index) => (
              <Skeleton key={index} className='h-12 w-full' />
            ))}
          </div>
        ) : logs.data.length === 0 ? (
          <SimediaEmptyState
            icon={<TerminalWindowIcon aria-hidden='true' className='size-5' />}
            title='No job logs yet'
            description='Background jobs appear here after the queue worker processes them.'
          />
        ) : (
          <div className='border-border overflow-hidden rounded-xl border'>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Job</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>HTTP</TableHead>
                  <TableHead>Duration</TableHead>
                  <TableHead>Time</TableHead>
                  <TableHead>Summary</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {logs.data.map((entry) => (
                  <TableRow
                    key={entry.id}
                    tabIndex={0}
                    className='cursor-pointer'
                    onClick={() => setSelected(entry)}
                    onKeyDown={(event) => {
                      if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault()
                        setSelected(entry)
                      }
                    }}
                  >
                    <TableCell>
                      <div className='flex min-w-0 flex-col'>
                        <span className='truncate font-medium'>{entry.job_label}</span>
                        <span className='text-muted-foreground truncate text-xs'>{entry.subject_label ?? entry.job_class}</span>
                      </div>
                    </TableCell>
                    <TableCell>
                      <Badge variant='outline' className={cn('gap-1 border-0', statusClass(entry.status))}>
                        <StatusIcon status={entry.status} />
                        {STATUS_LABEL[entry.status]}
                      </Badge>
                    </TableCell>
                    <TableCell>
                      <Badge variant={entry.http_status !== null && entry.http_status >= 400 ? 'destructive' : 'outline'} className='font-mono'>
                        {entry.http_status ?? '—'}
                      </Badge>
                    </TableCell>
                    <TableCell className='font-mono text-xs tabular-nums'>{formatDuration(entry.duration_ms)}</TableCell>
                    <TableCell className='text-muted-foreground whitespace-nowrap text-xs'>
                      {entry.created_at === null ? '—' : relativeTime(entry.created_at)}
                    </TableCell>
                    <TableCell className='max-w-64'>
                      <span className={cn('line-clamp-1 text-xs', entry.error_message === null ? 'text-muted-foreground' : 'text-destructive')}>
                        {entry.error_message ?? '—'}
                      </span>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}

        {meta.last_page > 1 ? (
          <div className='flex items-center justify-between text-xs'>
            <span className='text-muted-foreground'>
              Page {meta.current_page} of {meta.last_page} · {meta.total} logs
            </span>
            <div className='flex gap-2'>
              <Button
                variant='outline'
                size='sm'
                disabled={meta.current_page <= 1}
                onClick={() => router.get(pageHref(meta.current_page - 1, status, job), {}, { preserveScroll: true })}
              >
                Previous
              </Button>
              <Button
                variant='outline'
                size='sm'
                disabled={meta.current_page >= meta.last_page}
                onClick={() => router.get(pageHref(meta.current_page + 1, status, job), {}, { preserveScroll: true })}
              >
                Next
              </Button>
            </div>
          </div>
        ) : null}

        {selected !== null ? <JobLogDetailDialog log={selected} onClose={() => setSelected(null)} /> : null}
      </div>
    </AppLayout>
  )
}

const pageHref = (page: number, status: string, job: string): string => {
  const params = new URLSearchParams()

  params.set('page', String(page))

  if (status !== 'all') {
    params.set('status', status)
  }

  if (job !== 'all') {
    params.set('job', job)
  }

  return `/simedia/logs?${params.toString()}`
}

export default Logs

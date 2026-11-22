import { CheckCircleIcon, ClockIcon, SpinnerIcon, XCircleIcon } from '@phosphor-icons/react'

import { Badge } from '@/components/ui/badge'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'
import type { JobLogEntry, JobLogStatus } from '@/types/logs'

const STATUS_LABEL: Record<JobLogStatus, string> = {
  queued: 'Queued',
  running: 'Running',
  passed: 'Passed',
  failed: 'Failed'
}

const formatDuration = (milliseconds: number | null): string => {
  if (milliseconds === null) {
    return '—'
  }

  if (milliseconds < 1000) {
    return `${milliseconds} ms`
  }

  return `${(milliseconds / 1000).toFixed(1)} s`
}

const formatDate = (value: string | null): string =>
  value === null ? '—' : new Date(value).toLocaleString()

const StatusIcon = ({ status }: { status: JobLogStatus }) => {
  if (status === 'passed') {
    return <CheckCircleIcon aria-hidden='true' className='size-4' weight='bold' />
  }

  if (status === 'failed') {
    return <XCircleIcon aria-hidden='true' className='size-4' weight='bold' />
  }

  if (status === 'running') {
    return <SpinnerIcon aria-hidden='true' className='animate-spin' />
  }

  return <ClockIcon aria-hidden='true' className='size-4' />
}

export const JobLogDetailDialog = ({ log, onClose }: { log: JobLogEntry; onClose: () => void }) => {
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='max-h-[calc(100dvh-2rem)] overflow-y-auto p-0 sm:max-w-2xl'>
        <div className='border-border flex flex-col gap-2 border-b p-6 pr-12'>
          <DialogTitle className='text-xl leading-7'>{log.job_label}</DialogTitle>
          <DialogDescription className='flex flex-wrap items-center gap-2'>
            <Badge
              variant={log.status === 'failed' ? 'destructive' : 'secondary'}
              className={cn('gap-1', log.status === 'passed' && 'bg-brand text-brand-foreground')}
            >
              <StatusIcon status={log.status} />
              {STATUS_LABEL[log.status]}
            </Badge>
            <span className='font-mono text-xs'>{log.http_status === null ? 'HTTP —' : `HTTP ${log.http_status}`}</span>
            <span aria-hidden='true'>·</span>
            <span>{log.queue}</span>
            <span aria-hidden='true'>·</span>
            <span>{log.attempts} {log.attempts === 1 ? 'attempt' : 'attempts'}</span>
          </DialogDescription>
        </div>

        <div className='flex flex-col gap-4 p-6'>
          {log.subject_label !== null ? (
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>Subject</span>
              <span className='text-sm'>{log.subject_label}</span>
            </div>
          ) : null}

          <div className='grid gap-4 sm:grid-cols-2'>
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>Duration</span>
              <span className='text-sm tabular-nums'>{formatDuration(log.duration_ms)}</span>
            </div>
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>HTTP status</span>
              <span className='font-mono text-sm'>{log.http_status ?? '—'}</span>
            </div>
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>Started</span>
              <span className='text-sm'>{formatDate(log.started_at ?? log.created_at)}</span>
            </div>
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>Finished</span>
              <span className='text-sm'>{formatDate(log.finished_at)}</span>
            </div>
          </div>

          <div className='flex flex-col gap-1'>
            <span className='text-muted-foreground text-xs font-medium'>Job class</span>
            <code className='bg-muted break-all rounded-md px-2 py-1.5 text-xs'>{log.job_class}</code>
          </div>

          {log.error_message !== null ? (
            <div className='flex flex-col gap-1'>
              <span className='text-destructive text-xs font-medium'>Error</span>
              <pre className='border-destructive/30 bg-destructive/10 text-destructive overflow-x-auto rounded-md border p-3 text-xs whitespace-pre-wrap'>
                {log.error_message}
              </pre>
            </div>
          ) : null}

          {log.context !== null ? (
            <div className='flex flex-col gap-1'>
              <span className='text-muted-foreground text-xs font-medium'>Context</span>
              <pre className='bg-muted overflow-x-auto rounded-md p-3 text-xs whitespace-pre-wrap'>
                {JSON.stringify(log.context, null, 2)}
              </pre>
            </div>
          ) : null}
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default JobLogDetailDialog

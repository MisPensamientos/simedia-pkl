export type JobLogStatus = 'queued' | 'running' | 'passed' | 'failed'

export type JobLogEntry = {
  id: number
  job_class: string
  job_label: string
  subject_label: string | null
  queue: string
  status: JobLogStatus
  http_status: number | null
  attempts: number
  duration_ms: number | null
  error_message: string | null
  context: Record<string, unknown> | null
  started_at: string | null
  finished_at: string | null
  created_at: string | null
}

export type JobLogStats = {
  total: number
  passed: number
  failed: number
  running: number
}

export type JobLogPageProps = {
  logs: {
    data: JobLogEntry[]
    meta: { current_page: number; last_page: number; total: number; per_page: number }
  }
  stats: JobLogStats
  filters: { status: JobLogStatus | null; job: string | null }
  jobOptions: string[]
}

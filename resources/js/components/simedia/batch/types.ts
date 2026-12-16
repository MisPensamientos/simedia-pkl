import type { Content } from '@/types/narvia-types'

export type BatchAccount = {
  id: number
  handle: string
  location: string | null
  location_id: string | null
  template_id: string | null
  profile_picture_url: string | null
}

export type BatchReference = {
  id: number | string
  title: string
  source: string
  url: string
  image_url: string | null
  scope: 'national' | 'local' | 'instagram' | 'url'
  summary?: string | null
  published_at?: string | null
  location_id?: string | null
  location?: string | null
  type?: string | null
  usable?: boolean | null
}

export type BatchReferenceType = 'national' | 'local' | 'instagram' | 'url' | 'multi' | 'upload'

export type BatchUploadedMedia = {
  url: string
  kind: 'image' | 'video'
  cover_url?: string | null
}

export type BatchItem = {
  id: number
  status: string
  error: string | null
  reference_label?: string | null
  account: { id: number | null; handle: string | null }
  content: Content | null
}

export type BatchRun = {
  id: number
  title: string
  reference_type?: BatchReferenceType | null
  format?: string | null
  status: string
  total: number
  completed: number
  failed: number
  slide_count: number | null
  uploaded_media?: BatchUploadedMedia[] | null
  apply_template?: boolean
  auto_publish_mode?: 'review' | 'publish' | 'stagger' | null
  stagger_minutes?: number | null
  created_at: string | null
  items?: BatchItem[]
}

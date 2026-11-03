/**
 * Sample account rows for the Accounts page.
 *
 * Five fictional accounts: three connected Instagram accounts, one disconnected Instagram account
 * without an avatar, and one disconnected TikTok account. Four handles mirror the wizard's sample
 * accounts; `sample.daily` exists only here. These rows carry the connection fields the wizard's
 * rows do not.
 *
 * shortcut: `mockSecret` is invented sample data; a real product never sends credentials to the
 * client. Remove the field when Instagram OAuth lands.
 */

import type { Platform } from '@/configs/platforms'
import { MOCK_TEMPLATES } from '@/mock/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'

export type AccountRow = {
  id: number
  handle: string
  username: string
  location: string
  templateId: string
  platform: Platform['value']
  profilePictureUrl: string | null
  connected: boolean
  mockSecret: string
  connectedAt: string | null
  lastVerifiedAt: string | null
}

export const MOCK_ACCOUNT_ROWS: AccountRow[] = [
  {
    id: 1,
    handle: 'sample.newsroom',
    username: 'sample.newsroom',
    location: 'Jakarta',
    templateId: 'simedia-carousel-newsroom',
    platform: 'instagram',
    profilePictureUrl: '/mock/avatar-generic.svg',
    connected: true,
    mockSecret: 'newsroom-2026',
    connectedAt: '2026-10-01T00:00:00Z',
    lastVerifiedAt: '2026-10-30T02:15:00Z'
  },
  {
    id: 2,
    handle: 'sample.magazine',
    username: 'sample.magazine',
    location: 'Bandung',
    templateId: 'simedia-single-portal',
    platform: 'instagram',
    profilePictureUrl: '/mock/avatar-generic.svg',
    connected: true,
    mockSecret: 'magazine-2026',
    connectedAt: '2026-09-18T00:00:00Z',
    lastVerifiedAt: '2026-10-28T07:40:00Z'
  },
  {
    id: 3,
    handle: 'sample.coastal',
    username: 'sample.coastal',
    location: 'Belitung',
    templateId: 'simedia-carousel-broadcast',
    platform: 'instagram',
    profilePictureUrl: '/mock/avatar-generic.svg',
    connected: true,
    mockSecret: 'coastal-2026',
    connectedAt: '2026-08-30T00:00:00Z',
    lastVerifiedAt: '2026-10-27T03:05:00Z'
  },
  {
    id: 4,
    handle: 'sample.kitchen',
    username: 'sample.kitchen',
    location: 'Semarang',
    templateId: 'simedia-single-halftone',
    platform: 'instagram',
    profilePictureUrl: null,
    connected: false,
    mockSecret: 'kitchen-2026',
    connectedAt: null,
    lastVerifiedAt: null
  },
  {
    id: 5,
    handle: 'sample.daily',
    username: 'sample.daily',
    location: 'Surabaya',
    templateId: 'simedia-single-mono',
    platform: 'tiktok',
    profilePictureUrl: '/mock/avatar-generic.svg',
    connected: false,
    mockSecret: 'daily-2026',
    connectedAt: null,
    lastVerifiedAt: null
  }
]

export const templateFor = (row: AccountRow): NarviaTemplate =>
  MOCK_TEMPLATES.find((template) => template.id === row.templateId) ?? MOCK_TEMPLATES[0]

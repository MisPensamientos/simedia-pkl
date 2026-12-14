import { Fragment, useCallback, useEffect, useMemo, useState } from 'react'

import { FunnelIcon, LayoutIcon, MagnifyingGlassIcon, MapPinIcon, UsersThreeIcon, XIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { AccountDetailDialog } from '@/components/simedia/accounts/AccountDetailDialog'
import { AccountPlatformsStrip } from '@/components/simedia/accounts/AccountPlatformsStrip'
import { AccountSetupWizard } from '@/components/simedia/accounts/AccountSetupWizard'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useAccountsWatch } from '@/hooks/use-accounts-watch'
import AppLayout from '@/layouts/AppLayout'
import type { AccountRow } from '@/lib/accounts'
import type { NarviaTemplate, Province } from '@/types/narvia-types'
import { apiHeaders } from '@/lib/http'
import { cn } from '@/lib/utils'

type AccountsPageProps = {
  accounts: AccountRow[]
  provinces: Province[]
  customTemplates: NarviaTemplate[]
}

/** What every `/api/v1` call on this page answers: a JSON envelope, never a page. */
type ApiPayload = {
  ok: boolean
  status: number
  data?: Record<string, unknown> | null
  message?: string
  errors?: Record<string, string[]>
}

/**
 * One JSON call, tagged so Laravel's CSRF middleware accepts it.
 *
 * These endpoints answer JSON; going through Inertia's router instead left a raw JSON error body on
 * screen whenever a call failed, because Inertia expects a page back.
 */
const apiRequest = async (method: string, url: string, body?: unknown): Promise<ApiPayload> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(body !== undefined),
    ...(body === undefined ? {} : { body: JSON.stringify(body) })
  })

  const parsed = (await response.json().catch(() => null)) as Omit<ApiPayload, 'ok' | 'status'> | null

  return { ok: response.ok, status: response.status, ...(parsed ?? {}) }
}

/** The first thing the server said went wrong, in the order a reader would look for it. */
const apiReason = (payload: ApiPayload, fallback: string): string =>
  Object.values(payload.errors ?? {})[0]?.[0] ?? payload.message ?? fallback

/** Composio reports INITIATED for a moment after the browser comes back; these are the waits. */
const RETRY_DELAYS_MS = [1000, 2000, 4000]

/** Wait between two attempts at the same connection reference. */
const wait = (ms: number): Promise<void> => new Promise((resolve) => window.setTimeout(resolve, ms))

/**
 * Every account this workspace can publish from, with its location and connection state.
 *
 * The table keeps only what is needed to choose a row: the template and platform facts live in the
 * detail dialog the row opens.
 *
 * The connection toggle posts to the server and then reloads the page's props, so the table, the
 * three KPIs, and the dialog always read the same stored value.
 *
 * shortcut: loading and error states are unreachable while the props arrive with the page.
 */
const Accounts = () => {
  const { t, tText } = useLocale()
  const { accounts, provinces, customTemplates } = usePage<AccountsPageProps>().props
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [busy, setBusy] = useState(false)
  const [verifyingId, setVerifyingId] = useState<number | null>(null)
  const [deletingId, setDeletingId] = useState<number | null>(null)
  const [setupAccountId, setSetupAccountId] = useState<number | null>(null)
  const [editingTemplateAccountId, setEditingTemplateAccountId] = useState<number | null>(null)
  const [search, setSearch] = useState('')
  const [regionFilter, setRegionFilter] = useState<string>('all')
  const [locationFilter, setLocationFilter] = useState<string>('all')

  const rows = accounts
  const selected = rows.find((row) => row.id === selectedId) ?? null
  const editingTemplateAccount = rows.find((row) => row.id === editingTemplateAccountId) ?? null

  const { islandByProvince, islandOrder } = useMemo(() => {
    const map = new Map<string, string>()
    const order: string[] = []

    for (const province of provinces) {
      map.set(province.name.toLowerCase(), province.island)
      if (!order.includes(province.island)) {
        order.push(province.island)
      }
    }

    return { islandByProvince: map, islandOrder: order }
  }, [provinces])

  const regionOf = useCallback(
    (row: AccountRow): string => {
      const loc = row.location?.trim() ?? ''

      return loc !== '' ? (islandByProvince.get(loc.toLowerCase()) ?? t('Other')) : t('Unassigned')
    },
    [islandByProvince, t]
  )

  const availableRegions = useMemo(() => {
    const present = new Set<string>()
    for (const row of rows) {
      present.add(regionOf(row))
    }

    return [
      ...islandOrder.filter((island) => present.has(island)),
      ...[...present].filter((key) => !islandOrder.includes(key))
    ]
  }, [islandOrder, regionOf, rows])

  const availableLocations = useMemo(() => {
    const locations = new Set<string>()
    let hasUnassigned = false

    for (const row of rows) {
      if (regionFilter !== 'all' && regionOf(row) !== regionFilter) {
        continue
      }

      const loc = row.location?.trim() ?? ''
      if (loc === '') {
        hasUnassigned = true
      } else {
        locations.add(loc)
      }
    }

    const sorted = [...locations].sort((a, b) => a.localeCompare(b))

    return { sorted, hasUnassigned }
  }, [regionFilter, regionOf, rows])

  const filteredRows = useMemo(() => {
    const query = search.trim().toLowerCase()

    return rows.filter((row) => {
      if (regionFilter !== 'all' && regionOf(row) !== regionFilter) {
        return false
      }

      const loc = row.location?.trim() ?? ''

      if (locationFilter === '__unassigned__' && loc !== '') {
        return false
      }

      if (locationFilter !== 'all' && locationFilter !== '__unassigned__' && loc.toLowerCase() !== locationFilter.toLowerCase()) {
        return false
      }

      if (query !== '') {
        const hay = `${row.handle} ${loc}`.toLowerCase()
        if (!hay.includes(query)) {
          return false
        }
      }

      return true
    })
  }, [locationFilter, regionFilter, regionOf, rows, search])

  const hasActiveFilter = search.trim() !== '' || regionFilter !== 'all' || locationFilter !== 'all'

  const clearFilters = () => {
    setSearch('')
    setRegionFilter('all')
    setLocationFilter('all')
  }

  const openAccountAnalytics = (id: number) => {
    setSelectedId(null)
    router.visit(`/simedia/accounts/${id}`)
  }

  const groupedRows = useMemo(() => {
    const buckets = new Map<string, AccountRow[]>()
    for (const row of filteredRows) {
      const island = regionOf(row)
      const list = buckets.get(island) ?? []
      list.push(row)
      buckets.set(island, list)
    }

    const orderedKeys = [
      ...islandOrder.filter((island) => buckets.has(island)),
      ...[...buckets.keys()].filter((key) => !islandOrder.includes(key))
    ]

    return orderedKeys.map((region) => ({
      region,
      items: [...(buckets.get(region) ?? [])].sort((a, b) =>
        (a.location ?? '').localeCompare(b.location ?? '') || a.handle.localeCompare(b.handle)
      )
    }))
  }, [filteredRows, islandOrder, regionOf])

  // An account the wizard ran for, or one that came back from the provider incomplete. `location`
  // is the raw column: empty until step one is saved, so it separates "not set up yet" from
  // "deliberately chose the default template".
  const setupAccount =
    editingTemplateAccount ??
    rows.find((row) => row.id === setupAccountId) ??
    rows.find((row) => row.connected && row.location === '') ??
    null

  // Off while the wizard is open: its fields are local state, and a refresh would rewrite them.
  useAccountsWatch(setupAccount === null)

  /**
   * Send the operator to Composio's Connect Link.
   *
   * The session reference comes back first; only after the operator authorises the account does the
   * browser return here with `?connected_account_id=`, which is what `complete` consumes.
   *
   * A server that cannot reach the provider answers 422 with the reason. It is shown as it came, so
   * a missing API key is never mistaken for a click that did nothing.
   */
  const connect = async () => {
    setBusy(true)

    try {
      const payload = await apiRequest('POST', '/api/v1/instagram-accounts', {})

      if (!payload.ok || !payload.data?.redirect_url) {
        toast.error(apiReason(payload, `The account could not be connected (HTTP ${payload.status}).`))
        setBusy(false)

        return
      }

      window.location.assign(payload.data.redirect_url as string)
    } catch {
      toast.error(t('The account could not be connected. Check your connection and try again.'))
      setBusy(false)
    }
  }

  const verifyConnection = async (id: number) => {
    setVerifyingId(id)

    try {
      const payload = await apiRequest('POST', `/api/v1/instagram-accounts/${id}/verify`, {})

      if (!payload.ok) {
        toast.error(apiReason(payload, t('The account could not be verified.')))

        return
      }

      const connectedNow = payload.data?.connected === true
      const lastError = typeof payload.data?.last_error === 'string' ? payload.data.last_error : null

      if (connectedNow) {
        toast.success(t('Connection verified.'))
      } else {
        toast.error(lastError ?? 'The Instagram connection needs to be reconnected.')
      }

      router.reload()
    } catch {
      toast.error('The account could not be verified. Check your connection and try again.')
    } finally {
      setVerifyingId(null)
    }
  }

  const deleteAccount = async (id: number) => {
    setDeletingId(id)

    try {
      const payload = await apiRequest('DELETE', `/api/v1/instagram-accounts/${id}?purge=1`)

      if (!payload.ok) {
        toast.error(apiReason(payload, t('The account could not be deleted.')))

        return
      }

      setSelectedId(null)
      toast.success(t('Account deleted.'))
      router.reload()
    } catch {
      toast.error(t('The account could not be deleted. Check your connection and try again.'))
    } finally {
      setDeletingId(null)
    }
  }

  const toggleConnection = async (id: number) => {
    const row = rows.find((entry) => entry.id === id)

    if (!row?.connected) {
      void connect()

      return
    }

    // The endpoint answers JSON. Going through Inertia's router here replaced the page with a raw
    // JSON error body whenever the call failed, which is exactly what a failed revoke did.
    setBusy(true)

    try {
      const payload = await apiRequest('DELETE', `/api/v1/instagram-accounts/${id}?revoke=1`)

      if (!payload.ok) {
        toast.error(apiReason(payload, 'The account could not be disconnected.'))

        return
      }

      router.reload()
    } catch {
      toast.error(t('The account could not be disconnected. Check your connection and try again.'))
    } finally {
      setBusy(false)
    }
  }

  // Coming back from Composio: finish the session once, then reload so the rows reflect it.
  useEffect(() => {
    const reference = new URLSearchParams(window.location.search).get('connected_account_id')

    if (!reference) {
      return
    }

    let cancelled = false

    const complete = async () => {
      // 409 means the link is good and the provider is still finishing. The server keeps the session
      // until it is stored, so the same reference can simply be tried again.
      let payload = await apiRequest('POST', '/api/v1/instagram-accounts/complete', {
        connected_account_id: reference
      })

      for (const delay of RETRY_DELAYS_MS) {
        if (payload.status !== 409 || cancelled) {
          break
        }

        await wait(delay)

        if (cancelled) {
          return
        }

        payload = await apiRequest('POST', '/api/v1/instagram-accounts/complete', {
          connected_account_id: reference
        })
      }

      if (cancelled) {
        return
      }

      if (!payload.ok) {
        toast.error(apiReason(payload, 'The account could not be saved. Try connecting again.'))
        router.reload()

        return
      }

      window.history.replaceState({}, '', window.location.pathname)

      // A connection that has never been set up opens the wizard; one that has just reloads.
      const id = Number(payload.data?.id ?? 0)

      if (id > 0) {
        setSetupAccountId(id)
      }

      router.reload()
    }

    void complete()

    return () => {
      cancelled = true
    }
  }, [])

  const connected = rows.filter((row) => row.connected).length
  const kpis = [
    { label: t('Total accounts'), value: rows.length },
    { label: t('Connected'), value: connected },
    { label: t('Disconnected'), value: rows.length - connected }
  ]

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Accounts')}
          description={t('Connect the social accounts you publish from and check their status.')}
          actions={
            <Button disabled={busy} className='h-11 lg:h-9' onClick={() => void connect()}>
              {t('Connect account')}
            </Button>
          }
        />

        <div className='grid grid-cols-1 gap-3 sm:grid-cols-3'>
          {kpis.map((kpi) => (
            <Card key={tText(kpi.label)} size='sm' className='flex-1'>
              <CardHeader>
                <CardDescription>{tText(kpi.label)}</CardDescription>
                <p className='font-mono text-xl tabular-nums sm:text-2xl'>{kpi.value}</p>
              </CardHeader>
            </Card>
          ))}
        </div>

        {rows.length === 0 ? (
          <div className='flex flex-col gap-4'>
            <div className='border-border rounded-lg border border-dashed'>
              <SimediaEmptyState
                icon={<UsersThreeIcon aria-hidden='true' className='size-5' />}
                title={t('No accounts connected')}
                description={t('Connect an Instagram account to publish from it. Each account you connect appears here with its status.')}
              />
            </div>
            <AccountPlatformsStrip />
          </div>
        ) : (
          <>
            <div className='flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center'>
              <div className='relative min-w-0 flex-1 sm:max-w-xs'>
                <MagnifyingGlassIcon
                  aria-hidden='true'
                  className='text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2'
                />
                <Input
                  type='search'
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                  placeholder={t('Search handle or location…')}
                  aria-label={t('Search accounts')}
                  className='h-10 pl-9 text-sm sm:h-9'
                />
              </div>

              <div className='flex flex-wrap items-center gap-2'>
                <Select
                  value={regionFilter}
                  onValueChange={(value) => {
                    const next = value ?? 'all'
                    setRegionFilter(next)
                    setLocationFilter('all')
                  }}
                >
                  <SelectTrigger size='sm' className='h-10 min-w-[10.5rem] sm:h-9' aria-label={t('Filter by region')}>
                    <FunnelIcon aria-hidden='true' className='text-muted-foreground size-3.5 shrink-0' />
                    <SelectValue>
                      {regionFilter === 'all' ? t('All regions') : regionFilter}
                    </SelectValue>
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value='all'>{t('All regions')}</SelectItem>
                    {availableRegions.map((region) => (
                      <SelectItem key={region} value={region}>
                        {region}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>

                <Select
                  value={locationFilter}
                  onValueChange={(value) => setLocationFilter(value ?? 'all')}
                >
                  <SelectTrigger size='sm' className='h-10 min-w-[11.5rem] sm:h-9' aria-label={t('Filter by location')}>
                    <MapPinIcon aria-hidden='true' className='text-muted-foreground size-3.5 shrink-0' />
                    <SelectValue>
                      {locationFilter === 'all'
                        ? t('All locations')
                        : locationFilter === '__unassigned__'
                          ? t('No location set')
                          : locationFilter}
                    </SelectValue>
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value='all'>{t('All locations')}</SelectItem>
                    {availableLocations.sorted.map((loc) => (
                      <SelectItem key={loc} value={loc}>
                        {loc}
                      </SelectItem>
                    ))}
                    {availableLocations.hasUnassigned ? (
                      <SelectItem value='__unassigned__'>{t('No location set')}</SelectItem>
                    ) : null}
                  </SelectContent>
                </Select>

                {hasActiveFilter ? (
                  <Button
                    type='button'
                    variant='ghost'
                    size='sm'
                    className='text-muted-foreground h-10 gap-1 px-2.5 text-xs sm:h-9'
                    onClick={clearFilters}
                  >
                    <XIcon aria-hidden='true' className='size-3.5' />
                    {t('Clear filters')}
                  </Button>
                ) : null}
              </div>

              {hasActiveFilter ? (
                <span className='text-muted-foreground text-xs tabular-nums sm:ml-auto'>
                  {t('{shown} of {total} accounts', { shown: filteredRows.length, total: rows.length })}
                </span>
              ) : null}
            </div>

            {filteredRows.length === 0 ? (
              <div className='border-border rounded-lg border border-dashed'>
                <SimediaEmptyState
                  icon={<MapPinIcon aria-hidden='true' className='size-5' />}
                  title={t('No accounts match your filter')}
                  description={t('Try another region, province, or search keyword to see your accounts.')}
                  action={
                    <Button type='button' variant='outline' size='sm' onClick={clearFilters}>
                      {t('Clear filters')}
                    </Button>
                  }
                />
              </div>
            ) : (
              <>
            <div className='flex flex-col gap-4 sm:hidden'>
              {groupedRows.map((group) => (
                <section key={group.region} className='flex flex-col gap-2'>
                  <div className='flex items-center justify-between px-1'>
                    <h2 className='text-muted-foreground text-xs font-semibold tracking-wider uppercase'>
                      {group.region}
                    </h2>
                    <span className='text-muted-foreground text-xs tabular-nums'>
                      {group.items.length === 1
                        ? t('1 account')
                        : t('{count} accounts', { count: group.items.length })}
                    </span>
                  </div>
                  {group.items.map((row) => (
                    <div
                      key={row.id}
                      className='border-border flex min-h-16 w-full items-center gap-2 rounded-xl border p-2'
                    >
                      <button
                        type='button'
                        onClick={() => openAccountAnalytics(row.id)}
                        aria-label={t('View {handle} analytics', { handle: row.handle })}
                        className='hover:bg-muted/40 focus-visible:bg-muted/40 flex min-w-0 flex-1 items-center gap-3 rounded-lg p-1 text-left transition-colors outline-none'
                      >
                        <AccountAvatar src={row.profilePictureUrl} className='size-9' />
                        <span className='flex min-w-0 flex-1 flex-col gap-0.5'>
                          <span className='truncate text-sm font-medium'>{row.handle}</span>
                          <span className='text-muted-foreground truncate text-xs'>
                            {row.location || t('No location set')}
                          </span>
                        </span>
                        <span className='flex shrink-0 items-center gap-1.5 text-xs'>
                          <span aria-hidden='true' className={cn('size-1.5 rounded-full', row.connected ? 'bg-brand' : 'bg-destructive')} />
                          {row.connected ? t('Connected') : t('Disconnected')}
                        </span>
                      </button>

                      <Button
                        type='button'
                        variant='outline'
                        size='icon'
                        title={t('Preview template')}
                        aria-label={`View ${row.handle} details`}
                        className='text-muted-foreground hover:text-foreground size-10 shrink-0 rounded-lg'
                        onClick={() => setSelectedId(row.id)}
                      >
                        <LayoutIcon aria-hidden='true' className='size-4' />
                      </Button>
                    </div>
                  ))}
                </section>
              ))}
            </div>

            <ScrollArea orientation='horizontal' className='border-border hidden rounded-lg border sm:block'>
            {/* Fixed layout: the handle is `truncate`, so auto layout would size the column to the
                longest name. Columns split 40/24/16/20 so Location has room for
                `Kepulauan Bangka Belitung`, clicking any row opens Analytics, and the action cell
                opens the template preview dialog. */}
            <table className='w-full table-fixed text-sm'>
              <caption className='sr-only'>{t('Accounts')}</caption>
              <thead className='bg-muted/50 text-muted-foreground text-left text-xs'>
                <tr>
                  <th scope='col' className='w-full px-3 py-2.5 font-medium sm:w-[40%] sm:px-4'>{t('Account')}</th>
                  <th scope='col' className='w-32 px-3 py-2.5 font-medium sm:w-[24%] sm:px-4'>{t('Location')}</th>
                  <th scope='col' className='w-32 px-3 py-2.5 font-medium sm:w-[16%] sm:px-4'>{t('Status')}</th>
                  <th scope='col' className='w-40 px-3 py-2.5 text-right font-medium sm:w-[20%] sm:px-4'>
                    {t('Actions')}
                  </th>
                </tr>
              </thead>
              <tbody>
                {groupedRows.map((group) => (
                  <Fragment key={group.region}>
                    <tr className='border-border bg-muted/30 border-t'>
                      <th
                        colSpan={4}
                        scope='colgroup'
                        className='px-3 py-2 text-left sm:px-4'
                      >
                        <div className='flex items-center justify-between gap-2'>
                          <span className='text-muted-foreground text-xs font-semibold tracking-wider uppercase'>
                            {group.region}
                          </span>
                          <span className='text-muted-foreground text-xs font-normal tabular-nums'>
                            {group.items.length === 1
                              ? t('1 account')
                              : t('{count} accounts', { count: group.items.length })}
                          </span>
                        </div>
                      </th>
                    </tr>
                    {group.items.map((row) => (
                      <tr
                        key={row.id}
                        role='button'
                        tabIndex={0}
                        aria-label={t('View {handle} analytics', { handle: row.handle })}
                        onClick={() => openAccountAnalytics(row.id)}
                        onKeyDown={(event) => {
                          if (event.target !== event.currentTarget) {
                            return
                          }
                          if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault()
                            openAccountAnalytics(row.id)
                          }
                        }}
                        className='group border-border hover:bg-muted/50 focus-visible:bg-muted/50 cursor-pointer border-t transition-colors outline-none'
                      >
                        <td className='min-w-0 px-3 py-2.5 sm:px-4'>
                          <div className='flex min-w-0 items-center gap-2.5'>
                            <AccountAvatar src={row.profilePictureUrl} className='size-8' />
                            <span className='truncate font-medium'>{row.handle}</span>
                          </div>
                        </td>

                        <td className='truncate px-3 py-2.5 sm:px-4' title={row.location}>
                          {row.location || <span className='text-muted-foreground'>{t('No location set')}</span>}
                        </td>

                        <td className='px-3 py-2.5 sm:px-4'>
                          <span className='flex items-center gap-1.5'>
                            <span
                              aria-hidden='true'
                              className={cn(
                                'size-1.5 rounded-full',
                                row.connected ? 'bg-brand' : 'bg-destructive'
                              )}
                            />
                            {row.connected ? t('Connected') : t('Disconnected')}
                          </span>
                        </td>

                        <td className='px-3 py-2.5 text-right sm:px-4'>
                          <Button
                            type='button'
                            variant='outline'
                            size='sm'
                            aria-label={`View ${row.handle} details`}
                            className='h-8 gap-1.5 px-2.5 text-xs'
                            onClick={(event) => {
                              event.stopPropagation()
                              setSelectedId(row.id)
                            }}
                          >
                            <LayoutIcon aria-hidden='true' className='size-3.5' />
                            <span>{t('Preview template')}</span>
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </Fragment>
                ))}
              </tbody>
            </table>
            </ScrollArea>
              </>
            )}
          </>
        )}

        <AccountDetailDialog
          account={selected}
          templates={customTemplates}
          verifying={selected !== null && verifyingId === selected.id}
          deleting={selected !== null && deletingId === selected.id}
          onOpenChange={(open) => !open && setSelectedId(null)}
          onToggleConnection={toggleConnection}
          onVerifyConnection={verifyConnection}
          onDeleteAccount={deleteAccount}
          onChangeTemplate={(account) => {
            setSelectedId(null)
            setEditingTemplateAccountId(account.id)
          }}
          onViewAnalytics={(account) => openAccountAnalytics(account.id)}
        />

        {setupAccount ? (
          <AccountSetupWizard
            key={`${setupAccount.id}-${editingTemplateAccount ? 'template' : 'setup'}`}
            account={setupAccount}
            provinces={provinces}
            templates={customTemplates}
            initialStep={editingTemplateAccount ? 1 : 0}
            onCancel={editingTemplateAccount ? () => setEditingTemplateAccountId(null) : undefined}
            onSave={async (setup) => {
              const payload = await apiRequest(
                'PATCH',
                `/api/v1/instagram-accounts/${setupAccount.id}/setup`,
                setup
              )

              if (!payload.ok) {
                toast.error(apiReason(payload, 'The setup could not be saved.'))

                return
              }

              setSetupAccountId(null)
              setEditingTemplateAccountId(null)
              router.reload()
            }}
          />
        ) : null}
      </div>
    </AppLayout>
  )
}

export default Accounts

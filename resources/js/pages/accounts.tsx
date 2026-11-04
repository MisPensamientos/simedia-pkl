import { useEffect, useState } from 'react'

import { UsersThreeIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { AccountDetailDialog } from '@/components/simedia/accounts/AccountDetailDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import AppLayout from '@/layouts/AppLayout'
import { type AccountRow } from '@/lib/accounts'
import { cn } from '@/lib/utils'

type AccountsPageProps = {
  accounts: AccountRow[]
}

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
  const { accounts } = usePage<AccountsPageProps>().props
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [busy, setBusy] = useState(false)

  const rows = accounts
  const selected = rows.find((row) => row.id === selectedId) ?? null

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
      const response = await fetch('/api/v1/instagram-accounts', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        body: JSON.stringify({})
      })

      const payload = (await response.json().catch(() => null)) as {
        data?: { redirect_url?: string | null }
        message?: string
        errors?: Record<string, string[]>
      } | null

      if (!response.ok || !payload?.data?.redirect_url) {
        const reason =
          Object.values(payload?.errors ?? {})[0]?.[0] ??
          payload?.message ??
          `The account could not be connected (HTTP ${response.status}).`

        toast.error(reason)
        setBusy(false)

        return
      }

      window.location.assign(payload.data.redirect_url)
    } catch {
      toast.error('The account could not be connected. Check your connection and try again.')
      setBusy(false)
    }
  }

  const toggleConnection = (id: number) => {
    const row = rows.find((entry) => entry.id === id)

    if (row?.connected) {
      // Disconnecting also revokes the token at the provider, so a stale grant cannot publish.
      router.delete(`/api/v1/instagram-accounts/${id}?revoke=1`, { preserveScroll: true })

      return
    }

    void connect()
  }

  // Coming back from Composio: finish the session once, then reload so the rows reflect it.
  useEffect(() => {
    const reference = new URLSearchParams(window.location.search).get('connected_account_id')

    if (!reference) {
      return
    }

    let cancelled = false

    const complete = async () => {
      const response = await fetch('/api/v1/instagram-accounts/complete', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        body: JSON.stringify({ connected_account_id: reference })
      })

      if (cancelled) {
        return
      }

      if (!response.ok) {
        const payload = (await response.json().catch(() => null)) as {
          message?: string
          errors?: Record<string, string[]>
        } | null

        toast.error(
          Object.values(payload?.errors ?? {})[0]?.[0] ??
            payload?.message ??
            'The account could not be saved. Try connecting again.'
        )

        return
      }

      window.history.replaceState({}, '', window.location.pathname)
      router.reload()
    }

    void complete()

    return () => {
      cancelled = true
    }
  }, [])

  const connected = rows.filter((row) => row.connected).length
  const kpis = [
    { label: 'Total accounts', value: rows.length },
    { label: 'Connected', value: connected },
    { label: 'Disconnected', value: rows.length - connected }
  ]

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Accounts'
          description='Connect the social accounts you publish from and check their status.'
          actions={
          <Button disabled={busy} onClick={() => void connect()}>
            Connect account
          </Button>
        }
        />

        <div className='flex flex-col gap-3 sm:flex-row'>
          {kpis.map((kpi) => (
            <Card key={kpi.label} size='sm' className='flex-1'>
              <CardHeader>
                <CardDescription>{kpi.label}</CardDescription>
                <p className='font-mono text-2xl tabular-nums'>{kpi.value}</p>
              </CardHeader>
            </Card>
          ))}
        </div>

        {rows.length === 0 ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<UsersThreeIcon aria-hidden='true' className='size-5' />}
              title='No accounts connected'
              description='Connect an Instagram account to publish from it. Each account you connect appears here with its status.'
            />
          </div>
        ) : (
          <div className='border-border overflow-x-auto rounded-lg border'>
            {/* Fixed layout: the handle is `truncate`, so auto layout would size the column to the
                longest name. Account takes the remaining width while Location and Status keep
                enough room for `Disconnected` and its padding, down to a phone screen. */}
            <table className='w-full table-fixed text-sm'>
              <caption className='sr-only'>Accounts</caption>
              <thead className='bg-muted/50 text-muted-foreground text-left text-xs'>
                <tr>
                  <th scope='col' className='w-full px-3 py-2 font-medium sm:px-4'>Account</th>
                  <th scope='col' className='w-32 px-3 py-2 font-medium sm:px-4'>Location</th>
                  <th scope='col' className='w-32 px-3 py-2 font-medium sm:w-36 sm:px-4'>Status</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => (
                  <tr
                    key={row.id}
                    tabIndex={0}
                    aria-label={`View ${row.handle} details`}
                    onClick={() => setSelectedId(row.id)}
                    onKeyDown={(event) => {
                      if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault()
                        setSelectedId(row.id)
                      }
                    }}
                    className='border-border hover:bg-muted/40 focus-visible:bg-muted/40 cursor-pointer border-t outline-none'
                  >
                    <td className='min-w-0 px-3 py-2 sm:px-4'>
                      <div className='flex min-w-0 items-center gap-2'>
                        {row.profilePictureUrl ? (
                          <img
                            src={row.profilePictureUrl}
                            alt=''
                            width={32}
                            height={32}
                            decoding='async'
                            className='size-8 shrink-0 rounded-full object-cover'
                          />
                        ) : (
                          <span
                            aria-hidden='true'
                            className='bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold'
                          >
                            {row.handle.slice(0, 1).toUpperCase()}
                          </span>
                        )}
                        <div className='flex min-w-0 flex-col'>
                          <span className='truncate font-medium'>{row.handle}</span>
                          <span className='text-muted-foreground truncate text-xs'>{row.username}</span>
                        </div>
                      </div>
                    </td>

                    <td className='truncate px-3 py-2 sm:px-4'>{row.location}</td>

                    <td className='px-3 py-2 sm:px-4'>
                      <span className='flex items-center gap-1.5'>
                        <span
                          aria-hidden='true'
                          className={cn(
                            'size-1.5 rounded-full',
                            row.connected ? 'bg-brand' : 'bg-destructive'
                          )}
                        />
                        {row.connected ? 'Connected' : 'Disconnected'}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <AccountDetailDialog
          account={selected}
          onOpenChange={(open) => !open && setSelectedId(null)}
          onToggleConnection={toggleConnection}
        />
      </div>
    </AppLayout>
  )
}

export default Accounts

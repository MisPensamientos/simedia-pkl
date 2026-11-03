import { useState } from 'react'

import { UsersThreeIcon } from '@phosphor-icons/react'

import { AccountDetailDialog } from '@/components/simedia/accounts/AccountDetailDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import AppLayout from '@/layouts/AppLayout'
import { cn } from '@/lib/utils'
import { MOCK_ACCOUNT_ROWS, type AccountRow } from '@/mock/accounts'

/**
 * Every account this workspace can publish from, with its location and connection state.
 *
 * The table keeps only what is needed to choose a row: the template and platform facts live in the
 * detail dialog the row opens.
 *
 * Connect and disconnect flip one local override map. The table, the three KPIs, and the dialog all
 * read the same map, so the Connected count can never disagree with the rows under it.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 * shortcut: the connection override lives for this visit only, replace it with a request when the
 * reconnect endpoint exists.
 */
const Accounts = () => {
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [connectionOverrides, setConnectionOverrides] = useState<Record<number, boolean>>({})

  const isConnected = (row: AccountRow): boolean => connectionOverrides[row.id] ?? row.connected
  const rows = MOCK_ACCOUNT_ROWS.map((row) => ({ ...row, connected: isConnected(row) }))
  const selected = rows.find((row) => row.id === selectedId) ?? null

  const toggleConnection = (id: number) => {
    setConnectionOverrides((current) => {
      const row = MOCK_ACCOUNT_ROWS.find((entry) => entry.id === id)

      return row ? { ...current, [id]: !(current[id] ?? row.connected) } : current
    })
  }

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
          actions={<Button disabled>Connect account</Button>}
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

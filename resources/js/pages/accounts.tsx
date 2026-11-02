import { useState } from 'react'

import { ArrowRightIcon, UsersThreeIcon } from '@phosphor-icons/react'

import { AccountDetailDialog } from '@/components/simedia/accounts/AccountDetailDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { platforms } from '@/configs/platforms'
import AppLayout from '@/layouts/AppLayout'
import { cn } from '@/lib/utils'
import { MOCK_ACCOUNT_ROWS, templateFor } from '@/mock/accounts'

/**
 * Every account this workspace can publish from, with its template and its connection state.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
const Accounts = () => {
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const selected = MOCK_ACCOUNT_ROWS.find((row) => row.id === selectedId) ?? null

  const connected = MOCK_ACCOUNT_ROWS.filter((row) => row.connected).length
  const kpis = [
    { label: 'Total accounts', value: MOCK_ACCOUNT_ROWS.length },
    { label: 'Connected', value: connected },
    { label: 'Disconnected', value: MOCK_ACCOUNT_ROWS.length - connected }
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

        {MOCK_ACCOUNT_ROWS.length === 0 ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<UsersThreeIcon aria-hidden='true' className='size-5' />}
              title='No accounts connected'
              description='Connect an Instagram account to publish from it. Each account you connect appears here with its status.'
            />
          </div>
        ) : (
          <div className='border-border overflow-x-auto rounded-lg border'>
            <table className='w-full text-sm'>
              <caption className='sr-only'>Connected accounts</caption>
              <thead className='bg-muted/50 text-muted-foreground text-left text-xs'>
                <tr>
                  <th scope='col' className='hidden px-3 py-2 font-medium sm:table-cell'>ID</th>
                  <th scope='col' className='px-3 py-2 font-medium'>Account</th>
                  <th scope='col' className='hidden px-3 py-2 font-medium md:table-cell'>Location</th>
                  <th scope='col' className='hidden px-3 py-2 font-medium lg:table-cell'>Template</th>
                  <th scope='col' className='hidden px-3 py-2 font-medium sm:table-cell'>Platform</th>
                  <th scope='col' className='px-3 py-2 font-medium'>Status</th>
                  <th scope='col' className='px-3 py-2'>
                    <span className='sr-only'>Detail</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {MOCK_ACCOUNT_ROWS.map((row) => {
                  const platform = platforms.find((entry) => entry.value === row.platform)
                  const PlatformIcon = platform?.icon

                  return (
                    <tr
                      key={row.id}
                      onClick={() => setSelectedId(row.id)}
                      className='border-border hover:bg-muted/40 cursor-pointer border-t'
                    >
                      <td className='hidden px-3 py-2 tabular-nums sm:table-cell'>{row.id}</td>

                      <td className='min-w-0 px-3 py-2'>
                        <div className='flex min-w-0 items-center gap-2'>
                          {row.profilePictureUrl ? (
                            <img
                              src={row.profilePictureUrl}
                              alt=''
                              width={32}
                              height={32}
                              className='size-8 shrink-0 rounded-full object-cover'
                            />
                          ) : (
                            <span
                              aria-hidden='true'
                              className='bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold'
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

                      <td className='hidden px-3 py-2 md:table-cell'>{row.location}</td>
                      <td className='hidden px-3 py-2 lg:table-cell'>{templateFor(row).name}</td>

                      <td className='hidden px-3 py-2 sm:table-cell'>
                        <div className='flex flex-col'>
                          <span className='flex items-center gap-1.5'>
                            {PlatformIcon && <PlatformIcon aria-hidden='true' className='size-3.5' />}
                            {platform?.label ?? row.platform}
                          </span>
                          {platform?.readOnly && (
                            <span className='text-muted-foreground text-xs'>Read only</span>
                          )}
                        </div>
                      </td>

                      <td className='px-3 py-2'>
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

                      <td className='px-3 py-2 text-right'>
                        <Button
                          variant='ghost'
                          size='icon'
                          className='size-11'
                          aria-label={`View ${row.handle} details`}
                          onClick={() => setSelectedId(row.id)}
                        >
                          <ArrowRightIcon aria-hidden='true' />
                        </Button>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}

        <AccountDetailDialog
          account={selected}
          onOpenChange={(open) => !open && setSelectedId(null)}
        />
      </div>
    </AppLayout>
  )
}

export default Accounts

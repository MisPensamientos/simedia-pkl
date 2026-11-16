import { Skeleton } from '@/components/ui/skeleton'

export type ModuleSkeleton = 'dashboard' | 'content' | 'schedule' | 'analytics' | 'accounts' | 'sentiment' | 'batch'

const Heading = ({ action = true }: { action?: boolean }) => (
  <div className='flex items-center justify-between gap-4'>
    <div className='flex flex-col gap-2'>
      <Skeleton className='h-7 w-40' />
      <Skeleton className='h-4 w-72 max-w-full' />
    </div>
    {action ? <Skeleton className='h-9 w-32 rounded-lg' /> : null}
  </div>
)

const Chart = () => (
  <div className='border-border flex flex-col gap-3 rounded-xl border p-4'>
    <Skeleton className='h-4 w-36' />
    <Skeleton className='h-48 w-full' />
  </div>
)

const CardGrid = ({ count = 4 }: { count?: number }) => (
  <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4'>
    {Array.from({ length: count }, (_, index) => (
      <div key={index} className='border-border flex flex-col gap-3 rounded-xl border p-4'>
        <Skeleton className='aspect-[4/5] w-full' />
        <Skeleton className='h-4 w-3/4' />
        <Skeleton className='h-3 w-1/2' />
      </div>
    ))}
  </div>
)

const ReferenceGrid = ({ count = 8 }: { count?: number }) => (
  <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4'>
    {Array.from({ length: count }, (_, index) => (
      <div key={index} className='border-border flex flex-col overflow-hidden rounded-xl border'>
        <Skeleton className='aspect-[4/3] w-full rounded-none' />
        <div className='flex flex-col gap-2 p-3'>
          <Skeleton className='h-4 w-3/4' />
          <Skeleton className='h-3 w-1/2' />
        </div>
      </div>
    ))}
  </div>
)

/** A page-shaped placeholder while Inertia fetches the next module. */
export const PageSkeleton = ({ module }: { module: ModuleSkeleton }) => (
  <div className='mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 sm:px-6' aria-hidden='true'>
    <Heading />

    {module === 'dashboard' ? (
      <>
        <Skeleton className='h-16 w-full rounded-xl' />
        <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4'>
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className='h-24 rounded-xl' />
          ))}
        </div>
        <div className='grid gap-4 md:grid-cols-2'>
          <Chart />
          <Chart />
        </div>
        <div className='flex flex-col gap-3'>
          <Skeleton className='h-5 w-44' />
          <Skeleton className='h-48 w-full rounded-xl' />
        </div>
      </>
    ) : null}

    {module === 'content' ? (
      <>
        <div className='flex flex-wrap gap-2'>
          <Skeleton className='h-9 w-40 rounded-lg' />
          <Skeleton className='h-9 w-40 rounded-lg' />
          <Skeleton className='h-9 w-40 rounded-lg' />
        </div>
        <Skeleton className='h-9 w-64 rounded-lg' />
        <div className='flex gap-3 overflow-hidden'>
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className='h-64 w-52 shrink-0 rounded-xl' />
          ))}
        </div>
        <div className='columns-2 gap-0 md:columns-3 xl:columns-4'>
          {['aspect-[4/5]', 'aspect-[9/16]', 'aspect-[1/1]', 'aspect-[4/5]', 'aspect-[9/16]', 'aspect-[1/1]'].map(
            (aspect, index) => (
              <div key={`${aspect}-${index}`} className='mb-0 break-inside-avoid'>
                <Skeleton className={`${aspect} w-full rounded-none`} />
              </div>
            )
          )}
        </div>
      </>
    ) : null}

    {module === 'schedule' ? (
      <>
        <Heading />
        <div className='border-border flex flex-col gap-3 rounded-xl border p-3'>
          <div className='flex flex-wrap items-center gap-2'>
            <Skeleton className='h-9 w-32 rounded-lg' />
            <Skeleton className='h-9 w-24 rounded-lg' />
            <Skeleton className='h-9 w-24 rounded-lg' />
            <Skeleton className='h-9 flex-1 rounded-lg' />
          </div>
          <div className='grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7'>
            {Array.from({ length: 7 }, (_, index) => (
              <div key={index} className='border-border flex h-80 flex-col gap-2 rounded-lg border p-2'>
                <Skeleton className='h-4 w-16' />
                <Skeleton className='h-14 w-full rounded-md' />
                <Skeleton className='h-14 w-full rounded-md' />
              </div>
            ))}
          </div>
        </div>
      </>
    ) : null}

    {module === 'analytics' ? (
      <>
        <Skeleton className='h-10 w-full rounded-lg' />
        <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-4'>
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className='h-24 rounded-xl' />
          ))}
        </div>
        <Chart />
        <CardGrid count={4} />
      </>
    ) : null}

    {module === 'sentiment' ? (
      <>
        <Heading action={false} />
        <div className='border-border flex flex-col gap-3 rounded-xl border p-4 sm:p-5'>
          <Skeleton className='h-4 w-44' />
          <div className='flex gap-2'>
            <Skeleton className='h-11 flex-1 rounded-md' />
            <Skeleton className='h-11 w-24 rounded-md' />
          </div>
        </div>
        <div className='border-border flex flex-wrap items-end justify-between gap-3 border-b pb-3'>
          <div className='flex flex-col gap-2'>
            <Skeleton className='h-5 w-44' />
            <Skeleton className='h-3 w-52' />
          </div>
          <Skeleton className='h-9 w-32 rounded-lg' />
        </div>
        <ReferenceGrid />
      </>
    ) : null}

    {module === 'batch' ? (
      <>
        <Heading action={false} />
        <div className='grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_280px]'>
          <div className='border-border flex flex-col gap-4 rounded-xl border p-4'>
            <Skeleton className='h-5 w-28' />
            <div className='flex flex-wrap gap-2'>
              <Skeleton className='h-9 w-24 rounded-lg' />
              <Skeleton className='h-9 w-24 rounded-lg' />
              <Skeleton className='h-9 w-24 rounded-lg' />
            </div>
            <div className='grid grid-cols-2 gap-3'>
              {Array.from({ length: 4 }, (_, index) => (
                <Skeleton key={index} className='aspect-[4/3] w-full rounded-lg' />
              ))}
            </div>
          </div>
          <div className='border-border flex flex-col gap-3 rounded-xl border p-4'>
            <Skeleton className='h-5 w-24' />
            {Array.from({ length: 5 }, (_, index) => (
              <Skeleton key={index} className='h-10 w-full rounded-lg' />
            ))}
          </div>
        </div>
      </>
    ) : null}

    {module === 'accounts' ? (
      <div className='border-border overflow-hidden rounded-xl border'>
        <Skeleton className='h-12 w-full rounded-none' />
        {Array.from({ length: 6 }, (_, index) => (
          <div key={index} className='border-border flex items-center gap-4 border-t px-4 py-4'>
            <Skeleton className='size-9 rounded-full' />
            <Skeleton className='h-4 flex-1' />
            <Skeleton className='h-4 w-24' />
            <Skeleton className='h-4 w-16' />
          </div>
        ))}
      </div>
    ) : null}
  </div>
)

export default PageSkeleton

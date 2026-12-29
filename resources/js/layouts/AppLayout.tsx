'use client'

import { useEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react'

import { Head, usePage } from '@inertiajs/react'

import BottomNav from '@/components/layout/BottomNav'
import Footer from '@/components/layout/Footer'
import Header from '@/components/layout/Header'
import SidebarNav from '@/components/layout/Sidebar'
import { useTheme } from '@/components/ThemeProvider'
import { ScrollArea } from '@/components/ui/scroll-area'
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar'
import { Toaster } from '@/components/ui/sonner'
import { TooltipProvider } from '@/components/ui/tooltip'

const ThemedToaster = () => {
  const { resolvedTheme } = useTheme()

  return <Toaster theme={resolvedTheme} closeButton />
}

const PAGE_TITLES: Record<string, string> = {
  '/simedia/home': 'Dashboard',
  '/simedia/content': 'Content',
  '/simedia/content/create': 'Create',
  '/simedia/schedule': 'Schedule',
  '/simedia/search': 'Search',
  '/simedia/accounts': 'Accounts',
  '/simedia/analytics': 'Analytics',
  '/simedia/reports': 'Reports',
  '/simedia/logs': 'Logs',
  '/simedia/templates': 'Templates'
}

const pageTitle = (pathname: string): string => {
  if (/^\/simedia\/accounts\/[^/]+$/.test(pathname)) {
    return 'Account'
  }

  return PAGE_TITLES[pathname] ?? 'simedia'
}

const Shell = ({ children, sidebarPinned, onToggleSidebar }: { children: ReactNode; sidebarPinned: boolean; onToggleSidebar: () => void }) => {
  const { url } = usePage()
  const pathname = url.split('?')[0]
  const title = pageTitle(pathname)
  const viewportRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    viewportRef.current?.scrollTo({ top: 0 })
  }, [pathname])

  return (
    <div className='relative h-svh w-full min-w-0 overflow-hidden'>
      <div aria-hidden='true' className='simedia-aurora-bg pointer-events-none fixed inset-0 z-0' />
      <Head title={title === 'simedia' ? 'simedia — Instagram newsroom' : `${title} · simedia`} />
      <a
        href='#main-content'
        className='bg-background text-foreground focus-visible:ring-ring fixed -top-24 left-2 z-[100] rounded-md border px-3 py-2 text-sm font-medium shadow-md transition-[top] focus:top-2 focus:outline-none focus-visible:ring-2'
      >
        Skip to main content
      </a>

      <ScrollArea className='relative z-10 h-svh w-full' viewportRef={viewportRef} scrollbarClassName='z-[60]'>
        <div className='flex min-h-svh w-full min-w-0 flex-col'>
          <Header sidebarPinned={sidebarPinned} onToggleSidebar={onToggleSidebar} />

          <div className='flex flex-1 flex-col md:flex-row'>
            <SidebarNav pathname={pathname} pinned={sidebarPinned} />

            <SidebarInset className='flex min-w-0 flex-1 flex-col bg-transparent'>
              <div id='main-content' tabIndex={-1} className='size-full flex-1 px-4 pt-6 pb-24 sm:px-6 md:pb-6'>
                <div className='mx-auto w-full max-w-6xl'>{children}</div>
              </div>
              <Footer />
              <ThemedToaster />
            </SidebarInset>
          </div>
        </div>
      </ScrollArea>

      <BottomNav />
    </div>
  )
}

/**
 * Wraps every authenticated module page. `ThemeProvider` lives in `app.tsx` so the login screen
 * and every dashboard page stay in sync on the same theme state.
 */
const AppLayout = ({ children }: { children: ReactNode }) => {
  const [sidebarPinned, setSidebarPinned] = useState(false)

  return (
    <TooltipProvider>
      {/* The rail can be pinned open. Hover still previews the labels; the header toggle keeps them
          open after the pointer leaves. The icon rail is 4.5rem wide so a 44px touch target fits. */}
      <SidebarProvider
        open={false}
        onOpenChange={() => undefined}
        style={{ '--sidebar-width-icon': '4.5rem' } as CSSProperties}
      >
        <Shell sidebarPinned={sidebarPinned} onToggleSidebar={() => setSidebarPinned((pinned) => !pinned)}>
          {children}
        </Shell>
      </SidebarProvider>
    </TooltipProvider>
  )
}

export default AppLayout

'use client'

import { useState, type CSSProperties, type ReactNode } from 'react'

import { usePage } from '@inertiajs/react'

import BottomNav from '@/components/layout/BottomNav'
import Footer from '@/components/layout/Footer'
import Header from '@/components/layout/Header'
import SidebarNav from '@/components/layout/Sidebar'
import { ThemeProvider, useTheme } from '@/components/ThemeProvider'
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar'
import { Toaster } from '@/components/ui/sonner'
import { TooltipProvider } from '@/components/ui/tooltip'

const ThemedToaster = () => {
  const { resolvedTheme } = useTheme()

  return <Toaster theme={resolvedTheme} closeButton />
}

const Shell = ({ children, sidebarPinned, onToggleSidebar }: { children: ReactNode; sidebarPinned: boolean; onToggleSidebar: () => void }) => {
  const { url } = usePage()
  const pathname = url.split('?')[0]

  return (
    <div className='flex min-h-svh w-full min-w-0 flex-col'>
      <a
        href='#main-content'
        className='bg-background text-foreground focus-visible:ring-ring fixed -top-24 left-2 z-[100] rounded-md border px-3 py-2 text-sm font-medium shadow-md transition-[top] focus:top-2 focus:outline-none focus-visible:ring-2'
      >
        Skip to main content
      </a>

      <Header sidebarPinned={sidebarPinned} onToggleSidebar={onToggleSidebar} />

      <div className='flex flex-1 flex-col md:flex-row'>
        <SidebarNav pathname={pathname} pinned={sidebarPinned} />

        <SidebarInset className='flex min-w-0 flex-1 flex-col'>
          <div id='main-content' tabIndex={-1} className='size-full flex-1 px-4 pt-6 pb-24 sm:px-6 md:pb-6'>
            <div className='mx-auto w-full max-w-6xl'>{children}</div>
          </div>
          <Footer />
          <ThemedToaster />
        </SidebarInset>
      </div>

      <BottomNav />
    </div>
  )
}

/**
 * Wraps every module page. The theme provider lives here rather than in `app.tsx` so the shell owns
 * its own theme and the login page stays untouched.
 */
const AppLayout = ({ children }: { children: ReactNode }) => {
  const [sidebarPinned, setSidebarPinned] = useState(false)

  return (
  <ThemeProvider>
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
  </ThemeProvider>
  )
}

export default AppLayout

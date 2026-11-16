'use client'

import type { CSSProperties, ReactNode } from 'react'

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

const Shell = ({ children }: { children: ReactNode }) => {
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

      <Header />

      <div className='flex flex-1 flex-col md:flex-row'>
        <SidebarNav pathname={pathname} />

        <SidebarInset className='flex min-w-0 flex-1 flex-col'>
          <div id='main-content' tabIndex={-1} className='size-full flex-1 px-4 py-6 sm:px-6'>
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
const AppLayout = ({ children }: { children: ReactNode }) => (
  <ThemeProvider>
    <TooltipProvider>
      {/* Ctrl+B is deliberately unused (design.md §6): the rail narrows to icons and widens only on
          hover, so a keyboard toggle would widen it and shift the page. A controlled `open={false}`
          makes the sidebar provider's shortcut a no-op. The icon rail is 4.5rem wide so a 44px
          touch target fits inside it. */}
      <SidebarProvider
        open={false}
        onOpenChange={() => undefined}
        style={{ '--sidebar-width-icon': '4.5rem' } as CSSProperties}
      >
        <Shell>{children}</Shell>
      </SidebarProvider>
    </TooltipProvider>
  </ThemeProvider>
)

export default AppLayout

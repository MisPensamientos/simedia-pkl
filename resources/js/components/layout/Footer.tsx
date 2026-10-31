import themeConfig from '@/configs/themeConfig'

/** Quiet page footer. On small screens it also reserves room for the fixed bottom navigation. */
const Footer = () => (
  <footer className='text-muted-foreground border-border mt-auto border-t px-4 pt-3 pb-[calc(4.5rem+env(safe-area-inset-bottom))] text-xs sm:px-6 md:pb-3'>
    <p>
      ©{new Date().getFullYear()} {themeConfig.appName}
    </p>
  </footer>
)

export default Footer

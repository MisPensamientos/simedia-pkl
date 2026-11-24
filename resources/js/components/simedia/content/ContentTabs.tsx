import { useLocale } from '@/components/LocaleProvider'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'

export type ContentTab = 'all' | 'published' | 'drafts'

/**
 * Tabs, not three pages: the three lists differ only in which rows they show, and the counts are the
 * one fact a reader wants before choosing. The page renders the bodies, because the tab also drives
 * pagination and the dialog.
 */
export const ContentTabs = ({
  value,
  counts,
  onChange,
  draftsOnly = false
}: {
  value: ContentTab
  counts: { all?: number; published: number; drafts: number }
  onChange: (tab: ContentTab) => void
  /** Bulk selection is on: only drafts can be chosen, so the other two tabs are not offered. */
  draftsOnly?: boolean
}) => {
  const { tText } = useLocale()
  const tabs = ([
    { value: 'all', label: 'All', count: counts.all ?? counts.published + counts.drafts },
    { value: 'published', label: 'Published', count: counts.published },
    { value: 'drafts', label: 'Drafts', count: counts.drafts }
  ] satisfies { value: ContentTab; label: string; count: number }[]).filter(
    (tab) => !draftsOnly || tab.value === 'drafts'
  )

  return (
    <Tabs
      value={value}
      // Base UI's value is `string | number | null`; the only values rendered here are ours.
      onValueChange={(next) => onChange(next as ContentTab)}
    >
      <TabsList variant='line' className='h-auto min-h-14 p-1'>
        {tabs.map((tab) => (
          <TabsTrigger key={tab.value} value={tab.value} className='min-h-11'>
            {tText(tab.label)}
            <span className='text-muted-foreground ml-1 tabular-nums'>{tab.count}</span>
          </TabsTrigger>
        ))}
      </TabsList>
    </Tabs>
  )
}

export default ContentTabs

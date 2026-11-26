import { useState } from 'react'

import { PulseIcon, TrashIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { GenerationDialog } from '@/components/simedia/sentiment/GenerationDialog'
import { ManualArticleDialog } from '@/components/simedia/sentiment/ManualArticleDialog'
import { SentimentDetailDialog } from '@/components/simedia/sentiment/SentimentDetailDialog'
import { SentimentReferenceCard } from '@/components/simedia/sentiment/SentimentReferenceCard'
import { SentimentUrlBar } from '@/components/simedia/sentiment/SentimentUrlBar'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Skeleton } from '@/components/ui/skeleton'
import { contentRequest } from '@/lib/content-generation'
import AppLayout from '@/layouts/AppLayout'
import type { InstagramAccount } from '@/types/narvia-types'
import type { SentimentGenerationRequest, SentimentPost } from '@/types/sentiment'

type SentimentPageProps = {
  posts: SentimentPost[]
  accounts: InstagramAccount[]
}

const HistorySkeleton = () => (
  <div aria-hidden='true' className='grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
    {Array.from({ length: 8 }, (_, index) => (
      <div key={index} className='border-border flex flex-col overflow-hidden rounded-xl border'>
        <Skeleton className='aspect-[4/3] w-full rounded-none' />
        <div className='flex flex-col gap-2 p-4'>
          <Skeleton className='h-4 w-2/3' />
          <Skeleton className='h-4 w-full' />
          <Skeleton className='h-4 w-4/5' />
        </div>
      </div>
    ))}
  </div>
)

/**
 * Paste one post URL, read its verdict, and write a Pro or Contra draft.
 *
 * Scraping is a paid mutation, so it only runs on submit. The history is read from Inertia props;
 * opening the page never spends provider credit.
 */
const Sentiment = () => {
  const { t } = useLocale()
  const { posts, accounts } = usePage<SentimentPageProps>().props
  const [value, setValue] = useState('')
  const [scraping, setScraping] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [openId, setOpenId] = useState<number | null>(null)
  const [generation, setGeneration] = useState<SentimentGenerationRequest | null>(null)
  const [clearOpen, setClearOpen] = useState(false)
  const [clearing, setClearing] = useState(false)
  const [manualOpen, setManualOpen] = useState(false)

  const scrape = async () => {
    const url = value.trim()

    if (url === '') {
      setError(t('Paste a post or article URL first.'))

      return
    }

    let parsed: URL

    try {
      parsed = new URL(url)
    } catch {
      setError(t('Enter a valid http or https URL.'))

      return
    }

    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      setError(t('Enter a valid http or https URL.'))

      return
    }

    setScraping(true)
    setError(null)

    try {
      const response = await contentRequest<{ data: SentimentPost }>('POST', '/api/v1/sentiment-posts', { url })
      setValue('')
      setOpenId(response.data.id)
      router.reload({ only: ['posts'] })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The post could not be scraped.'))
    } finally {
      setScraping(false)
    }
  }

  const clearHistory = async () => {
    setClearing(true)

    try {
      await contentRequest<{ data: { deleted: number } }>('DELETE', '/api/v1/sentiment-posts')
      setClearOpen(false)
      setOpenId(null)
      setGeneration(null)
      router.reload({ only: ['posts'] })
      toast.success(t('Sentiment history cleared.'))
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : t('The sentiment history could not be cleared.'))
    } finally {
      setClearing(false)
    }
  }

  const open = posts.find((post) => post.id === openId) ?? null

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Sentiment')}
          description={t('Paste a post or article link, then generate a counter or supporting draft.')}
        />

        <SentimentUrlBar
          value={value}
          scraping={scraping}
          error={error}
          onValueChange={setValue}
          onSubmit={() => void scrape()}
          onManualOpen={() => setManualOpen(true)}
        />

        {scraping ? (
          <section aria-label='Scraping post' aria-busy='true' className='flex flex-col gap-4'>
            <p role='status' className='text-muted-foreground text-sm'>
              Reading the link. This can take a moment.
            </p>
            <HistorySkeleton />
          </section>
        ) : posts.length === 0 ? (
          <SimediaEmptyState
            icon={<PulseIcon aria-hidden='true' className='size-5' />}
            title={t('No posts yet')}
            description={t('Paste a link above. Each post is kept in your history and can seed a Pro or Contra draft.')}
          />
        ) : (
          <section aria-labelledby='sentiment-history' className='flex flex-col gap-4'>
            <div className='border-border flex flex-wrap items-end justify-between gap-x-6 gap-y-2 border-b pb-3'>
              <div className='flex min-w-0 flex-col gap-0.5'>
                <h2 id='sentiment-history' className='font-heading text-lg font-medium'>
                  {t('Recent posts')}
                </h2>
                <p className='text-muted-foreground text-xs'>
                  {t('{count} posts scraped', { count: posts.length })}
                </p>
              </div>
              <Button type='button' variant='outline' size='sm' disabled={clearing} onClick={() => setClearOpen(true)} aria-label={t('Clear all scraped sentiment posts')}>
                <TrashIcon aria-hidden='true' />
                {clearing ? t('Clearing…') : t('Clear')}
              </Button>
            </div>

            <div className='grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
              {posts.map((post) => (
                <SentimentReferenceCard
                  key={post.id}
                  reference={{ kind: 'post', post }}
                  onOpen={() => setOpenId(post.id)}
                />
              ))}
            </div>
          </section>
        )}

        {open !== null ? (
          <SentimentDetailDialog
            post={open}
            accounts={accounts}
            onGenerate={(request) => {
              setOpenId(null)
              setGeneration(request)
            }}
            onClose={() => setOpenId(null)}
          />
        ) : null}

        {generation !== null ? (
          <GenerationDialog request={generation} onClose={() => setGeneration(null)} />
        ) : null}

        <ManualArticleDialog
          open={manualOpen}
          initialUrl={value.trim()}
          onOpenChange={setManualOpen}
          onCreated={(post) => {
            setValue('')
            setError(null)
            setOpenId(post.id)
            router.reload({ only: ['posts'] })
          }}
        />

        <Dialog open={clearOpen} onOpenChange={setClearOpen}>
          <DialogContent className='sm:max-w-md'>
            <DialogTitle>{t('Clear sentiment history')}</DialogTitle>
            <DialogDescription>
              {t('This removes every scraped post from Sentiment. Generated Content drafts stay in Content.')}
            </DialogDescription>
            <div className='flex justify-end gap-2'>
              <Button type='button' variant='outline' disabled={clearing} onClick={() => setClearOpen(false)}>{t('Cancel')}</Button>
              <Button type='button' variant='destructive' disabled={clearing} onClick={() => void clearHistory()}>
                {clearing ? t('Clearing…') : t('Clear history')}
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  )
}

export default Sentiment

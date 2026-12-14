import { useEffect, useState } from 'react'

import { MagicWandIcon, PencilSimpleIcon, SwatchesIcon, TrashIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { TemplateBuilderDialog } from '@/components/simedia/templates/TemplateBuilderDialog'
import { TemplateManualWorkspace } from '@/components/simedia/templates/TemplateManualWorkspace'
import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '@/components/ui/dialog'
import { Skeleton } from '@/components/ui/skeleton'
import { TEMPLATE_SAMPLE_PHOTO_URL } from '@/configs/templates'
import { contentRequest } from '@/lib/content-generation'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import AppLayout from '@/layouts/AppLayout'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { CustomTemplateConfig } from '@/types/template-config'

type TemplatesPageProps = {
  customTemplates: NarviaTemplate[]
}

const TemplateCard = ({
  template,
  onEdit,
  onDelete
}: {
  template: NarviaTemplate
  onEdit?: () => void
  onDelete?: () => void
}) => {
  const { t } = useLocale()

  return (
  <article className='border-border bg-card flex flex-col overflow-hidden rounded-xl border'>
    <div className='bg-muted relative aspect-[4/5] overflow-hidden'>
      <TemplateSlide
        aspect='4/5'
        layout={template.layout}
        customConfig={template.customConfig ?? null}
        imageUrl={TEMPLATE_SAMPLE_PHOTO_URL}
        framing={DEFAULT_FRAMING}
        category='BERITA'
        headline='A headline from your story'
        opening='A short explanation of the point this slide makes.'
        handle='@sample.newsroom'
        showSource={template.customConfig?.slots.source !== false}
        newsSource='Sumber: Kompas.com'
        textStyle={DEFAULT_TEXT_STYLE}
        role='cover'
        className='h-full! w-full!'
      />
    </div>
    <div className='flex flex-col gap-2 p-4'>
      <div className='flex items-start justify-between gap-2'>
        <div className='flex min-w-0 flex-col'>
          <h2 className='truncate text-sm font-medium'>{template.name}</h2>
          <p className='text-muted-foreground line-clamp-2 text-xs'>{template.description}</p>
        </div>
        <span className='text-muted-foreground shrink-0 text-[10px] uppercase'>{template.id.startsWith('custom-') ? t('Custom') : t('Default')}</span>
      </div>
      <div className='flex gap-1'>
        {onEdit ? (
          <Button type='button' size='sm' variant='outline' onClick={onEdit}>
            <PencilSimpleIcon aria-hidden='true' /> {t('Edit')}
          </Button>
        ) : null}
        {onDelete ? (
          <Button type='button' size='sm' variant='ghost' className='text-destructive ml-auto' onClick={onDelete}>
            <TrashIcon aria-hidden='true' /> {t('Delete')}
          </Button>
        ) : null}
      </div>
    </div>
  </article>
  )
}

const Templates = () => {
  const { t } = useLocale()
  const { customTemplates } = usePage<TemplatesPageProps>().props
  const [editing, setEditing] = useState<NarviaTemplate | null>(null)
  const [creatingManual, setCreatingManual] = useState(false)
  const [manualDraft, setManualDraft] = useState<{ name: string; description: string; config: CustomTemplateConfig } | null>(null)
  const [creatingAi, setCreatingAi] = useState(false)
  const [pendingDelete, setPendingDelete] = useState<NarviaTemplate | null>(null)
  const [deleting, setDeleting] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    const mode = new URLSearchParams(window.location.search).get('create')

    if (mode === 'manual') {
      setCreatingManual(true)
      window.history.replaceState({}, '', window.location.pathname)
    } else if (mode === 'ai') {
      setCreatingAi(true)
      window.history.replaceState({}, '', window.location.pathname)
    }
  }, [])

  const confirmRemove = async () => {
    if (pendingDelete === null || deleting) {
      return
    }

    const target = pendingDelete
    setDeleting(true)
    setError(null)

    try {
      await contentRequest<{ data: { deleted: boolean } }>('DELETE', `/api/v1/templates/${target.id}`)
      setPendingDelete(null)
      toast.success(t('Template deleted.'))
      setLoading(true)
      router.reload({
        only: ['customTemplates'],
        onFinish: () => {
          setLoading(false)
          setDeleting(false)
        }
      })
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : t('The template could not be deleted.')
      setError(message)
      toast.error(message)
      setPendingDelete(null)
      setDeleting(false)
    }
  }

  const reload = () => {
    setEditing(null)
    setCreatingManual(false)
    setManualDraft(null)
    setCreatingAi(false)
    router.reload({ only: ['customTemplates'] })
  }

  return (
    <AppLayout>
      <div className='flex flex-col gap-8'>
        <div className='flex flex-wrap items-start justify-between gap-4'>
          <SimediaPageHeader
            title={t('Templates')}
            description={t('Preview available templates or create a new one from a reference image with AI Vision.')}
          />
          <div className='flex flex-wrap items-center gap-2'>
            <Button type='button' variant='outline' onClick={() => setCreatingAi(true)}>
              <MagicWandIcon aria-hidden='true' />
              {t('Create from reference (AI)')}
            </Button>
            <Button type='button' onClick={() => setCreatingManual(true)}>
              {t('Create template')}
            </Button>
          </div>
        </div>

        {error !== null ? <p role='alert' className='border-destructive/40 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm'>{error}</p> : null}

        <section className='flex flex-col gap-4'>
          <div>
            <h2 className='font-heading text-lg font-medium'>{t('Your templates')}</h2>
            <p className='text-muted-foreground text-xs'>{t('Default and custom designs owned by your account. Every template can be edited.')}</p>
          </div>

          {loading ? (
            <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' aria-label={t('Loading templates')}>
              {Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className='aspect-[4/5] rounded-xl' />)}
            </div>
          ) : customTemplates.length === 0 ? (
            <SimediaEmptyState
              icon={<SwatchesIcon aria-hidden='true' className='size-5' />}
              title={t('No templates yet')}
              description={t('Preview available templates or create a new one from a reference image with AI Vision.')}
              action={
                <Button type='button' onClick={() => setCreatingManual(true)}>
                  {t('Create template')}
                </Button>
              }
            />
          ) : (
            <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
              {customTemplates.map((template) => (
                <TemplateCard
                  key={template.id}
                  template={template}
                  onEdit={() => setEditing(template)}
                  onDelete={() => setPendingDelete(template)}
                />
              ))}
            </div>
          )}
        </section>

        {creatingManual ? (
          <TemplateManualWorkspace
            template={null}
            initialDraft={manualDraft}
            onClose={() => {
              setCreatingManual(false)
              setManualDraft(null)
            }}
            onSaved={reload}
          />
        ) : null}
        {editing !== null ? <TemplateManualWorkspace template={editing} onClose={() => setEditing(null)} onSaved={reload} /> : null}
        {creatingAi ? (
          <TemplateBuilderDialog
            template={null}
            onClose={() => setCreatingAi(false)}
            onSaved={reload}
            onOpenInWorkspace={(draft) => {
              setCreatingAi(false)
              setManualDraft(draft)
              setCreatingManual(true)
            }}
          />
        ) : null}
        <Dialog
          open={pendingDelete !== null}
          onOpenChange={(open) => {
            if (!open && !deleting) {
              setPendingDelete(null)
            }
          }}
        >
          <DialogContent closeLabel={t('Close')}>
            <DialogHeader>
              <DialogTitle>{t('Delete template?')}</DialogTitle>
              <DialogDescription>
                {pendingDelete !== null
                  ? t('Deleting "{name}" removes it from your templates. It cannot be undone.', { name: pendingDelete.name })
                  : ''}
              </DialogDescription>
            </DialogHeader>
            <DialogFooter>
              <Button type='button' variant='outline' disabled={deleting} onClick={() => setPendingDelete(null)}>
                {t('Cancel')}
              </Button>
              <Button type='button' variant='destructive' disabled={deleting} onClick={() => void confirmRemove()}>
                {deleting ? t('Deleting…') : t('Delete template')}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  )
}

export default Templates

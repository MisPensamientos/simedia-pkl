import { useState } from 'react'

import { CopyIcon, PencilSimpleIcon, PlusIcon, SwatchesIcon, TrashIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'

import { TemplateBuilderDialog } from '@/components/simedia/templates/TemplateBuilderDialog'
import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { PICKABLE_TEMPLATES } from '@/configs/templates'
import { contentRequest } from '@/lib/content-generation'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import AppLayout from '@/layouts/AppLayout'
import type { NarviaTemplate } from '@/types/narvia-types'

type TemplatesPageProps = {
  customTemplates: NarviaTemplate[]
}

const TemplateCard = ({
  template,
  onEdit,
  onDuplicate,
  onDelete
}: {
  template: NarviaTemplate
  onEdit?: () => void
  onDuplicate?: () => void
  onDelete?: () => void
}) => (
  <article className='border-border bg-card flex flex-col overflow-hidden rounded-xl border'>
    <div className='bg-muted relative aspect-[4/5] overflow-hidden'>
      <TemplateSlide
        aspect='4/5'
        layout={template.layout}
        customConfig={template.customConfig ?? null}
        imageUrl={null}
        framing={DEFAULT_FRAMING}
        category='BERITA'
        headline='A story headline'
        opening='A short explanation of the story.'
        handle='@sample.newsroom'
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
        <span className='text-muted-foreground shrink-0 text-[10px] uppercase'>{template.id.startsWith('custom-') ? 'Custom' : 'Built-in'}</span>
      </div>
      <div className='flex gap-1'>
        {onEdit ? (
          <Button type='button' size='sm' variant='outline' onClick={onEdit}>
            <PencilSimpleIcon aria-hidden='true' /> Edit
          </Button>
        ) : null}
        {onDuplicate ? (
          <Button type='button' size='sm' variant='outline' onClick={onDuplicate}>
            <CopyIcon aria-hidden='true' /> Duplicate
          </Button>
        ) : null}
        {onDelete ? (
          <Button type='button' size='sm' variant='ghost' className='text-destructive ml-auto' onClick={onDelete}>
            <TrashIcon aria-hidden='true' /> Delete
          </Button>
        ) : null}
      </div>
    </div>
  </article>
)

const Templates = () => {
  const { customTemplates } = usePage<TemplatesPageProps>().props
  const [editing, setEditing] = useState<NarviaTemplate | null>(null)
  const [creating, setCreating] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const remove = async (template: NarviaTemplate) => {
    setLoading(true)
    setError(null)

    try {
      await contentRequest<{ data: { deleted: boolean } }>('DELETE', `/api/v1/templates/${template.id}`)
      router.reload({ only: ['customTemplates'], onFinish: () => setLoading(false) })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The template could not be deleted.')
      setLoading(false)
    }
  }

  const reload = () => {
    setEditing(null)
    setCreating(false)
    router.reload({ only: ['customTemplates'] })
  }

  return (
    <AppLayout>
      <div className='flex flex-col gap-8'>
        <div className='flex flex-wrap items-start justify-between gap-4'>
          <SimediaPageHeader
            title='Templates'
            description='Build a custom overlay from a transparent PNG frame and a reference design, then use it across Accounts and Create.'
          />
          <Button type='button' onClick={() => setCreating(true)}>
            <PlusIcon aria-hidden='true' /> Create template
          </Button>
        </div>

        {error !== null ? <p role='alert' className='border-destructive/40 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm'>{error}</p> : null}

        <section className='flex flex-col gap-4'>
          <div>
            <h2 className='font-heading text-lg font-medium'>Your templates</h2>
            <p className='text-muted-foreground text-xs'>Custom designs owned by your account.</p>
          </div>

          {loading ? (
            <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' aria-label='Loading templates'>
              {Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className='aspect-[4/5] rounded-xl' />)}
            </div>
          ) : customTemplates.length === 0 ? (
            <SimediaEmptyState
              icon={<SwatchesIcon aria-hidden='true' className='size-5' />}
              title='No custom templates yet'
              description='Create one from a transparent PNG frame, or duplicate a built-in design to start.'
            />
          ) : (
            <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
              {customTemplates.map((template) => (
                <TemplateCard
                  key={template.id}
                  template={template}
                  onEdit={() => setEditing(template)}
                  onDuplicate={() => setEditing({ ...template, id: 'new', name: `${template.name} copy` })}
                  onDelete={() => void remove(template)}
                />
              ))}
            </div>
          )}
        </section>

        <section className='flex flex-col gap-4'>
          <div>
            <h2 className='font-heading text-lg font-medium'>Built-in templates</h2>
            <p className='text-muted-foreground text-xs'>Ready-made designs. Duplicate one to customize it.</p>
          </div>
          <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
            {PICKABLE_TEMPLATES.map((template) => (
              <TemplateCard
                key={template.id}
                template={template}
                onDuplicate={() => setEditing({ ...template, id: 'new', name: `${template.name} custom` })}
              />
            ))}
          </div>
        </section>

        {creating ? <TemplateBuilderDialog template={null} onClose={() => setCreating(false)} onSaved={reload} /> : null}
        {editing !== null ? <TemplateBuilderDialog template={editing} onClose={() => setEditing(null)} onSaved={reload} /> : null}
      </div>
    </AppLayout>
  )
}

export default Templates

import { useRef, useState } from 'react'

import { MagicWandIcon, SpinnerGapIcon } from '@phosphor-icons/react'
import { router } from '@inertiajs/react'

import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { contentRequest } from '@/lib/content-generation'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import { DEFAULT_CUSTOM_TEMPLATE_CONFIG, type CustomTemplateConfig } from '@/types/template-config'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { WizardAspect } from '@/types/wizard'

const RATIOS: WizardAspect[] = ['4/5', '1/1', '9/16']
const ROLES: { id: TemplateRole; label: string }[] = [
  { id: 'cover', label: 'Cover' },
  { id: 'content', label: 'Content' },
  { id: 'cta', label: 'Closing' }
]

const upload = async (url: string, file: File, fields: Record<string, string> = {}): Promise<Record<string, unknown>> => {
  const body = new FormData()
  body.append('file', file)

  for (const [key, value] of Object.entries(fields)) {
    body.append(key, value)
  }
  const response = await fetch(url, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body
  })
  const payload = (await response.json().catch(() => null)) as { data?: Record<string, unknown>; message?: string } | null

  if (!response.ok) {
    throw new Error(payload?.message ?? `Upload failed (HTTP ${response.status}).`)
  }

  return payload?.data ?? {}
}

export const TemplateBuilderDialog = ({
  template,
  onClose,
  onSaved
}: {
  template: NarviaTemplate | null
  onClose: () => void
  onSaved: () => void
}) => {
  const [name, setName] = useState(template?.name ?? 'Custom template')
  const [description, setDescription] = useState(template?.description ?? '')
  const [config, setConfig] = useState<CustomTemplateConfig>(template?.customConfig ?? DEFAULT_CUSTOM_TEMPLATE_CONFIG)
  const [role, setRole] = useState<TemplateRole>('cover')
  const [aspect, setAspect] = useState<WizardAspect>('4/5')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [instruction, setInstruction] = useState('')
  const [refining, setRefining] = useState(false)
  const [samplePhoto, setSamplePhoto] = useState(true)
  const referenceInput = useRef<HTMLInputElement>(null)
  const [referenceFile, setReferenceFile] = useState<File | null>(null)
  const [referencePreview, setReferencePreview] = useState<string | null>(null)

  const patchConfig = (patch: (current: CustomTemplateConfig) => CustomTemplateConfig) => {
    setConfig((current) => patch(current))
  }

  const analyze = async () => {
    if (referenceFile === null) {
      setError('Choose a reference image first.')

      return
    }

    setBusy(true)
    setError(null)

    try {
      const data = await upload('/api/v1/templates/analyze', referenceFile, { slots: JSON.stringify(config.slots) })
      const suggested = typeof data.suggested_name === 'string' ? data.suggested_name : name
      const next = data.config as CustomTemplateConfig | undefined

      if (next === undefined) {
        throw new Error('The reference returned no layout.')
      }

      setName(suggested)
      setConfig({ ...DEFAULT_CUSTOM_TEMPLATE_CONFIG, ...next })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The reference could not be analyzed.')
    } finally {
      setBusy(false)
    }
  }

  const refine = async () => {
    if (instruction.trim() === '' || !config.html || !config.css) {
      setError('Enter an instruction and analyze a reference first.')

      return
    }

    setRefining(true)
    setError(null)

    try {
      const response = await contentRequest<{ data: { html: string; css: string; slots: CustomTemplateConfig['slots'] } }>(
        'POST',
        '/api/v1/templates/refine',
        { html: config.html, css: config.css, instruction: instruction.trim(), slots: config.slots }
      )
      setConfig((current) => ({ ...current, ...response.data }))
      setInstruction('')
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The template could not be refined.')
    } finally {
      setRefining(false)
    }
  }

  const save = async () => {
    setBusy(true)
    setError(null)

    try {
      const body = { name: name.trim(), description: description.trim() || null, content_type: 'Carousel', config }
      const isCustom = template?.id.startsWith('custom-') === true
      const response = await contentRequest<{ data: NarviaTemplate }>(
        isCustom ? 'PATCH' : 'POST',
        isCustom ? `/api/v1/templates/${template?.id}` : '/api/v1/templates',
        body
      )

      if (response.data === undefined) {
        throw new Error('The template could not be saved.')
      }

      onSaved()
      router.reload()
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The template could not be saved.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='flex h-[min(56rem,calc(100dvh-2rem))] flex-col overflow-hidden p-0 sm:max-w-5xl'>
        <div className='border-border flex shrink-0 items-start justify-between border-b p-5 pr-12'>
          <div className='flex flex-col gap-1'>
            <DialogTitle className='text-xl'>{template?.id.startsWith('custom-') ? 'Edit template' : 'Create template'}</DialogTitle>
            <DialogDescription>Upload a reference image, choose the input slots, then generate the overlay with AI Vision.</DialogDescription>
          </div>
          <Button type='button' size='sm' onClick={() => void save()} disabled={busy || name.trim() === '' || (template === null && !config.html?.trim())}>
            {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
            Save template
          </Button>
        </div>

        <div className='grid min-h-0 flex-1 gap-0 overflow-hidden md:grid-cols-[minmax(0,1fr)_22rem]'>
          <div className='bg-muted/40 flex min-h-[320px] flex-col items-center justify-center gap-4 overflow-auto p-5'>
            <div className='flex items-center gap-2'>
              <Select value={role} onValueChange={(value) => setRole((value ?? 'cover') as TemplateRole)}>
                <SelectTrigger size='sm' className='w-32'><SelectValue /></SelectTrigger>
                <SelectContent>{ROLES.map((item) => <SelectItem key={item.id} value={item.id}>{item.label}</SelectItem>)}</SelectContent>
              </Select>
              <Select value={aspect} onValueChange={(value) => setAspect((value ?? '4/5') as WizardAspect)}>
                <SelectTrigger size='sm' className='w-24'><SelectValue /></SelectTrigger>
                <SelectContent>{RATIOS.map((item) => <SelectItem key={item} value={item}>{item}</SelectItem>)}</SelectContent>
              </Select>
            </div>
            <TemplateSlide
              aspect={aspect}
              imageUrl={samplePhoto ? 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=1080&q=80' : null}
              layout='custom-overlay'
              customConfig={config}
              slideIndex={role === 'cover' ? 0 : 1}
              slideCount={3}
              framing={DEFAULT_FRAMING}
              category='BERITA'
              headline={role === 'cta' ? 'Closing thought' : 'A headline from your story'}
              opening='A short explanation of the point this slide makes.'
              handle='@sample.newsroom'
              textStyle={DEFAULT_TEXT_STYLE}
              role={role}
              templateEnabled={Boolean(config.html?.trim()) || template !== null}
              showSource={config.slots.source !== false}
              newsSource='Sumber: Kompas.com'
              onSlotOffsetChange={(slot, offset) => patchConfig((current) => ({ ...current, slotOffsets: { ...current.slotOffsets, [slot]: offset } }))}
              className='max-h-[calc(100%-4rem)] w-auto shadow-lg'
            />
            <p className='text-muted-foreground text-xs'>{config.html?.trim() ? 'Drag any text or badge on the preview to adjust its position.' : 'Upload a reference image and click Generate template.'}</p>
            <div className='flex items-center gap-3 text-xs'>
              <Button type='button' size='sm' variant='ghost' onClick={() => setSamplePhoto((current) => !current)}>
                {samplePhoto ? 'Synthetic backdrop' : 'Sample photo'}
              </Button>
              <span className='text-muted-foreground'>Preview · {role} · {aspect}</span>
            </div>
          </div>

          <div className='min-h-0 overflow-y-auto border-l p-4'>
            <div className='flex flex-col gap-4'>
              {error !== null ? <p role='alert' className='text-destructive text-sm'>{error}</p> : null}

              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='template-name'>Name</Label>
                <Input id='template-name' value={name} onChange={(event) => setName(event.target.value)} maxLength={80} />
                <Label htmlFor='template-description'>Description</Label>
                <Textarea id='template-description' value={description} onChange={(event) => setDescription(event.target.value)} maxLength={200} rows={2} />
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Auto-fill from reference</p>
                <p className='text-muted-foreground text-xs'>PNG, JPG, or WebP screenshot of a design.</p>
                <input
                  ref={referenceInput}
                  type='file'
                  accept='image/png,image/jpeg,image/webp'
                  hidden
                  onChange={(event) => {
                    const file = event.target.files?.[0] ?? null
                    setReferenceFile(file)
                    setReferencePreview(file === null ? null : URL.createObjectURL(file))
                  }}
                />
                <Button type='button' size='sm' variant='outline' disabled={busy} onClick={() => referenceInput.current?.click()}>
                  <MagicWandIcon aria-hidden='true' />
                  Choose reference image
                </Button>
                {referencePreview !== null ? <img src={referencePreview} alt='Reference design' className='border-border mt-1 max-h-32 w-full rounded-md border object-contain' /> : null}
                <Button type='button' size='sm' disabled={busy || referenceFile === null} onClick={() => void analyze()}>
                  {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <MagicWandIcon aria-hidden='true' />}
                  Generate template
                </Button>
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <div className='flex items-center justify-between gap-2'>
                  <p className='text-sm font-medium'>Active slots</p>
                  <Button type='button' size='sm' variant='ghost' disabled={Object.keys(config.slotOffsets ?? {}).length === 0} onClick={() => patchConfig((current) => ({ ...current, slotOffsets: {} }))}>
                    Reset positions
                  </Button>
                </div>
                {(Object.keys(config.slots) as (keyof CustomTemplateConfig['slots'])[]).map((key) => (
                  <label key={key} className='flex items-center justify-between gap-2 text-xs capitalize'>
                    {key}
                    <Switch checked={config.slots[key]} onCheckedChange={(checked) => patchConfig((current) => ({ ...current, slots: { ...current.slots, [key]: checked } }))} />
                  </label>
                ))}
              </div>
              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Refine with AI</p>
                <Textarea value={instruction} onChange={(event) => setInstruction(event.target.value)} rows={2} placeholder='e.g. Make the blue card taller and move the badge up' maxLength={500} />
                <Button type='button' size='sm' variant='outline' disabled={refining || busy} onClick={() => void refine()}>
                  {refining ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <MagicWandIcon aria-hidden='true' />}
                  Refine
                </Button>
              </div>

              <details className='border-border border-t pt-4'>
                <summary className='cursor-pointer text-sm font-medium'>Advanced: Edit HTML / CSS</summary>
                <div className='mt-2 flex flex-col gap-2'>
                  <label className='text-muted-foreground text-xs'>HTML</label>
                  <Textarea value={config.html ?? ''} onChange={(event) => patchConfig((current) => ({ ...current, html: event.target.value }))} rows={6} className='font-mono text-xs' />
                  <label className='text-muted-foreground text-xs'>CSS</label>
                  <Textarea value={config.css ?? ''} onChange={(event) => patchConfig((current) => ({ ...current, css: event.target.value }))} rows={6} className='font-mono text-xs' />
                </div>
              </details>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Colors</p>
                {(['accent', 'tag', 'ink', 'footer'] as const).map((key) => (
                  <label key={key} className='flex items-center justify-between gap-2 text-xs capitalize'>
                    {key}
                    <Input
                      className='h-8 w-40 font-mono text-xs'
                      value={config.colors[key]}
                      onChange={(event) => patchConfig((current) => ({ ...current, colors: { ...current.colors, [key]: event.target.value } }))}
                    />
                  </label>
                ))}
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Text placement</p>
                <div className='flex gap-2'>
                  <Select value={config.layout.verticalAlign} onValueChange={(value) => patchConfig((current) => ({ ...current, layout: { ...current.layout, verticalAlign: (value ?? 'bottom') as CustomTemplateConfig['layout']['verticalAlign'] } }))}>
                    <SelectTrigger size='sm' className='w-28'><SelectValue /></SelectTrigger>
                    <SelectContent><SelectItem value='top'>Top</SelectItem><SelectItem value='center'>Center</SelectItem><SelectItem value='bottom'>Bottom</SelectItem></SelectContent>
                  </Select>
                  <Select value={config.layout.textAlign} onValueChange={(value) => patchConfig((current) => ({ ...current, layout: { ...current.layout, textAlign: (value ?? 'left') as CustomTemplateConfig['layout']['textAlign'] } }))}>
                    <SelectTrigger size='sm' className='w-28'><SelectValue /></SelectTrigger>
                    <SelectContent><SelectItem value='left'>Left</SelectItem><SelectItem value='center'>Center</SelectItem></SelectContent>
                  </Select>
                </div>
                <label className='flex items-center justify-between gap-2 text-xs'>
                  Scrim opacity
                  <Input type='number' min={0} max={100} className='h-8 w-20' value={config.colors.scrimOpacity} onChange={(event) => patchConfig((current) => ({ ...current, colors: { ...current.colors, scrimOpacity: Math.max(0, Math.min(100, Number(event.target.value) || 0)) } }))} />
                </label>
              </div>

            </div>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default TemplateBuilderDialog

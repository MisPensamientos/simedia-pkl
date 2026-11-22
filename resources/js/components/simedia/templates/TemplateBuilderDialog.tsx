import { useRef, useState } from 'react'

import { ImageSquareIcon, MagicWandIcon, SpinnerGapIcon } from '@phosphor-icons/react'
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

const upload = async (url: string, file: File): Promise<Record<string, unknown>> => {
  const body = new FormData()
  body.append('file', file)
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
  const frameInputs = useRef<Record<string, HTMLInputElement | null>>({})
  const referenceInput = useRef<HTMLInputElement>(null)

  const patchConfig = (patch: (current: CustomTemplateConfig) => CustomTemplateConfig) => {
    setConfig((current) => patch(current))
  }

  const analyze = async (file: File) => {
    setBusy(true)
    setError(null)

    try {
      const data = await upload('/api/v1/templates/analyze', file)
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

  const uploadFrame = async (frame: 'cover' | 'content' | 'cta', file: File) => {
    setBusy(true)
    setError(null)

    try {
      const data = await upload('/api/v1/templates/frames', file)
      const url = typeof data.url === 'string' ? data.url : null

      if (url === null) {
        throw new Error('The frame upload returned no URL.')
      }

      patchConfig((current) => ({ ...current, frames: { ...current.frames, [frame]: url } }))
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The frame could not be uploaded.')
    } finally {
      setBusy(false)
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
            <DialogDescription>Upload a transparent PNG frame and/or a reference design; the AI can propose the layout.</DialogDescription>
          </div>
          <Button type='button' size='sm' onClick={() => void save()} disabled={busy || name.trim() === ''}>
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
              layout='custom-overlay'
              customConfig={config}
              slideIndex={role === 'cover' ? 0 : 1}
              slideCount={3}
              imageUrl={null}
              framing={DEFAULT_FRAMING}
              category='BERITA'
              headline={role === 'cta' ? 'Closing thought' : 'A headline from your story'}
              opening='A short explanation of the point this slide makes.'
              handle='@sample.newsroom'
              textStyle={DEFAULT_TEXT_STYLE}
              role={role}
              className='max-h-[calc(100%-4rem)] w-auto shadow-lg'
            />
            <p className='text-muted-foreground text-xs'>Preview · {role} · {aspect}</p>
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
                <input ref={referenceInput} type='file' accept='image/png,image/jpeg,image/webp' hidden onChange={(event) => { const file = event.target.files?.[0]; if (file) void analyze(file) }} />
                <Button type='button' size='sm' variant='outline' disabled={busy} onClick={() => referenceInput.current?.click()}>
                  <MagicWandIcon aria-hidden='true' />
                  Analyze reference
                </Button>
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Transparent PNG frames</p>
                {ROLES.map((item) => (
                  <div key={item.id} className='flex items-center gap-2'>
                    <span className='text-muted-foreground w-16 text-xs'>{item.label}</span>
                    <input ref={(node) => { frameInputs.current[item.id] = node }} type='file' accept='image/png,image/webp' hidden onChange={(event) => { const file = event.target.files?.[0]; if (file) void uploadFrame(item.id as 'cover' | 'content' | 'cta', file) }} />
                    <Button type='button' size='sm' variant='outline' disabled={busy} onClick={() => frameInputs.current[item.id]?.click()}>
                      <ImageSquareIcon aria-hidden='true' />
                      Upload
                    </Button>
                  </div>
                ))}
              </div>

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

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>Active slots</p>
                {(Object.keys(config.slots) as (keyof CustomTemplateConfig['slots'])[]).map((key) => (
                  <label key={key} className='flex items-center justify-between gap-2 text-xs capitalize'>
                    {key}
                    <Switch checked={config.slots[key]} onCheckedChange={(checked) => patchConfig((current) => ({ ...current, slots: { ...current.slots, [key]: checked } }))} />
                  </label>
                ))}
              </div>
            </div>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default TemplateBuilderDialog

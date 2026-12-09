import { useCallback, useEffect, useRef, useState } from 'react'

import { ArrowClockwiseIcon, ArrowCounterClockwiseIcon, ArrowsOutSimpleIcon, MagicWandIcon, SpinnerGapIcon, TrashIcon, UploadSimpleIcon } from '@phosphor-icons/react'
import { router } from '@inertiajs/react'

import CarouselArrow from '@/components/simedia/CarouselArrow'
import SlideDots from '@/components/simedia/SlideDots'
import { TemplateLayerInspector } from '@/components/simedia/templates/TemplateLayerInspector'
import { TemplateLayerList } from '@/components/simedia/templates/TemplateLayerList'
import { uploadTemplateLogoAsset } from '@/components/simedia/templates/TemplateLayerPalette'
import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
import { useLocale } from '@/components/LocaleProvider'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { TEMPLATE_SAMPLE_PHOTO_URL } from '@/configs/templates'
import { contentRequest } from '@/lib/content-generation'
import { cn } from '@/lib/utils'
import { apiHeaders } from '@/lib/http'
import { createLogoLayer, duplicateLayer } from '@/lib/template-layers'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import { ROLE_SAMPLE_COPY, ROLE_SLOT_DEFINITIONS, hasRoleDesign, patchRoleTemplateConfig, resolveRoleTemplateConfig, toRoleKey } from '@/lib/template-role-config'
import { DEFAULT_CUSTOM_TEMPLATE_CONFIG, type CustomTemplateConfig, type CustomTemplateFrameKey, type RoleTemplateDesign, type StyleTargetKey, type TemplateLayer } from '@/types/template-config'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { WizardAspect } from '@/types/wizard'

const CHECKERBOARD_STYLE = {
  backgroundImage:
    'linear-gradient(45deg, rgba(128,128,128,0.28) 25%, transparent 25%), linear-gradient(-45deg, rgba(128,128,128,0.28) 25%, transparent 25%), linear-gradient(45deg, transparent 75%, rgba(128,128,128,0.28) 75%), linear-gradient(-45deg, transparent 75%, rgba(128,128,128,0.28) 75%)',
  backgroundSize: '10px 10px',
  backgroundPosition: '0 0, 0 5px, 5px -5px, -5px 0px'
}

const hasUnfilledLogoLayer = (config: CustomTemplateConfig): boolean => {
  const isMissing = (layers?: TemplateLayer[]) =>
    (layers ?? []).some((layer) => layer.type === 'logo' && layer.visible && (!layer.src || layer.src.trim() === ''))

  if (config.designMode === 'per-role') {
    return (['cover', 'content', 'cta'] as const).some((key) => isMissing(config.roles?.[key]?.layers))
  }

  return isMissing(config.layers)
}

const SHARED_SLOT_LABELS: Record<keyof CustomTemplateConfig['slots'], string> = {
  category: 'Category',
  headline: 'Headline',
  opening: 'Opening',
  handle: 'Handle',
  source: 'Source'
}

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
    headers: apiHeaders(false),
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
  onSaved,
  onOpenInWorkspace
}: {
  template: NarviaTemplate | null
  onClose: () => void
  onSaved: () => void
  onOpenInWorkspace?: (draft: { name: string; description: string; config: CustomTemplateConfig }) => void
}) => {
  const { t, tText } = useLocale()
  const [name, setName] = useState(template?.name ?? t('Custom template'))
  const [description, setDescription] = useState(template?.description ?? '')
  const [history, setHistory] = useState<{
    present: CustomTemplateConfig
    past: CustomTemplateConfig[]
    future: CustomTemplateConfig[]
  }>({
    present: template?.customConfig ?? DEFAULT_CUSTOM_TEMPLATE_CONFIG,
    past: [],
    future: []
  })
  const config = history.present
  const lastHistoryPush = useRef<number>(0)
  const [role, setRole] = useState<TemplateRole>('cover')
  const [aspect, setAspect] = useState<WizardAspect>('4/5')
  const [mobilePane, setMobilePane] = useState<'preview' | 'edit'>('preview')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [instruction, setInstruction] = useState('')
  const [refining, setRefining] = useState(false)
  const [samplePhoto, setSamplePhoto] = useState(true)
  const [selectedTarget, setSelectedTarget] = useState<StyleTargetKey | null>(null)
  const [selectedTargets, setSelectedTargets] = useState<StyleTargetKey[]>([])
  const [selectedLayerId, setSelectedLayerId] = useState<string | null>(null)
  const [selectedLayerIds, setSelectedLayerIds] = useState<string[]>([])
  const [uploadingLogo, setUploadingLogo] = useState(false)
  const [logoError, setLogoError] = useState<string | null>(null)
  const logoInputRef = useRef<HTMLInputElement>(null)
  const [fontSizeDraft, setFontSizeDraft] = useState<{ target: StyleTargetKey; value: string } | null>(null)
  const [availableTargets, setAvailableTargets] = useState<StyleTargetKey[]>([])
  const referenceInput = useRef<HTMLInputElement>(null)
  const [references, setReferences] = useState<Record<CustomTemplateFrameKey, { file: File | null; preview: string | null }>>({
    cover: { file: null, preview: null },
    content: { file: null, preview: null },
    cta: { file: null, preview: null }
  })
  const activeRoleKey = toRoleKey(role)
  const activeConfig = resolveRoleTemplateConfig(config, role)
  const activeLogoLayer = activeConfig.layers.find((layer) => layer.type === 'logo') ?? null
  const pendingLogo = hasUnfilledLogoLayer(config)
  const referenceRole = config.designMode === 'per-role' ? activeRoleKey : 'cover'
  const activeReference = references[referenceRole]
  const sample = ROLE_SAMPLE_COPY[activeRoleKey]
  const roleSlots = ROLE_SLOT_DEFINITIONS[activeRoleKey]
  const activeSlotDefinitions = config.designMode === 'per-role'
    ? roleSlots
    : (Object.keys(config.slots) as (keyof CustomTemplateConfig['slots'])[]).map((key) => ({
        key,
        label: SHARED_SLOT_LABELS[key]
      }))
  const hasAnyDesign = config.designMode === 'per-role'
    ? (['cover', 'content', 'cta'] as const).some((item) => hasRoleDesign(config, item))
    : Boolean(config.html?.trim()) || (config.layers?.length ?? 0) > 0
  const selectedLayer = selectedLayerId !== null
    ? (activeConfig.layers.find((item) => item.id === selectedLayerId) ?? null)
    : null

  const commitConfig = useCallback((updater: (current: CustomTemplateConfig) => CustomTemplateConfig, coalesce = false) => {
    const now = Date.now()
    const shouldPush = !coalesce || now - lastHistoryPush.current > 400
    lastHistoryPush.current = now

    setHistory((prev) => {
      const next = updater(prev.present)
      if (next === prev.present) return prev

      return {
        present: next,
        past: shouldPush ? [...prev.past.slice(-49), prev.present] : prev.past,
        future: []
      }
    })
  }, [])

  const undo = useCallback(() => {
    setHistory((prev) => {
      if (prev.past.length === 0) return prev
      const previous = prev.past[prev.past.length - 1]

      return {
        present: previous,
        past: prev.past.slice(0, -1),
        future: [prev.present, ...prev.future.slice(0, 49)]
      }
    })
  }, [])

  const redo = useCallback(() => {
    setHistory((prev) => {
      if (prev.future.length === 0) return prev
      const [next, ...rest] = prev.future

      return {
        present: next,
        past: [...prev.past.slice(-49), prev.present],
        future: rest
      }
    })
  }, [])

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      if (target !== null && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) {
        return
      }
      if (!(event.ctrlKey || event.metaKey)) return
      const key = event.key.toLowerCase()
      if (key === 'z' && !event.shiftKey) {
        event.preventDefault()
        undo()
      } else if (key === 'y' || (key === 'z' && event.shiftKey)) {
        event.preventDefault()
        redo()
      }
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [undo, redo])

  const patchActive = (updater: (current: RoleTemplateDesign) => RoleTemplateDesign, coalesce = false) => {
    commitConfig((current) => patchRoleTemplateConfig(current, activeRoleKey, updater), coalesce)
  }

  const selectRole = (next: TemplateRole) => {
    setRole(next)
    setSelectedTarget(null)
    setSelectedTargets([])
    setSelectedLayerId(null)
    setSelectedLayerIds([])
  }

  const updateLayer = (id: string, patch: Partial<TemplateLayer>, coalesce = false) => {
    patchActive((current) => ({
      ...current,
      layers: (current.layers ?? []).map((item) => (item.id === id ? { ...item, ...patch } : item))
    }), coalesce)
  }

  const updateLayersBatch = (updates: Record<string, Partial<TemplateLayer>>, coalesce = false) => {
    patchActive((current) => ({
      ...current,
      layers: (current.layers ?? []).map((item) => (updates[item.id] !== undefined ? { ...item, ...updates[item.id] } : item))
    }), coalesce)
  }

  const deleteLayers = (ids: string[]) => {
    const idSet = new Set(ids)
    patchActive((current) => ({
      ...current,
      layers: (current.layers ?? []).filter((item) => !idSet.has(item.id))
    }))
    setSelectedLayerId((current) => (current !== null && idSet.has(current) ? null : current))
    setSelectedLayerIds((current) => current.filter((item) => !idSet.has(item)))
  }

  const moveLayer = (id: string, direction: 'up' | 'down') => {
    patchActive((current) => {
      const list = current.layers ?? []
      const index = list.findIndex((item) => item.id === id)
      if (index === -1) return current
      const targetIndex = direction === 'up' ? index + 1 : index - 1
      if (targetIndex < 0 || targetIndex >= list.length) return current
      const next = [...list]
      const [moved] = next.splice(index, 1)
      next.splice(targetIndex, 0, moved)

      return { ...current, layers: next }
    })
  }

  const duplicateLayerById = (id: string) => {
    const source = activeConfig.layers.find((item) => item.id === id)
    if (source === undefined) return
    const copy = duplicateLayer(source)
    patchActive((current) => {
      const list = current.layers ?? []
      const idx = list.findIndex((item) => item.id === id)

      return {
        ...current,
        layers: idx === -1 ? [...list, copy] : [...list.slice(0, idx + 1), copy, ...list.slice(idx + 1)]
      }
    })
    setSelectedLayerId(copy.id)
    setSelectedLayerIds([copy.id])
  }

  const handleLogoUpload = async (file: File | null) => {
    if (file === null) return
    setUploadingLogo(true)
    setLogoError(null)

    try {
      const asset = await uploadTemplateLogoAsset(file)
      const baseName = file.name.replace(/\.[^.]+$/, '').trim() || 'Brand logo'

      if (activeLogoLayer !== null) {
        const isCircle = (activeLogoLayer.borderRadius ?? 0) >= 900
        const ratio = asset.width && asset.height && asset.width > 0 ? asset.height / asset.width : null
        const nextHeight = isCircle
          ? activeLogoLayer.width
          : ratio !== null
            ? Math.round(Math.max(4, Math.min(48, activeLogoLayer.width * ratio)) * 10) / 10
            : activeLogoLayer.height

        updateLayer(activeLogoLayer.id, {
          src: asset.url,
          name: baseName.slice(0, 48),
          naturalWidth: asset.width,
          naturalHeight: asset.height,
          height: nextHeight
        })
        setSelectedLayerId(activeLogoLayer.id)
        setSelectedLayerIds([activeLogoLayer.id])
      } else {
        const created = createLogoLayer({
          src: asset.url,
          naturalWidth: asset.width,
          naturalHeight: asset.height,
          name: baseName.slice(0, 48)
        })
        patchActive((current) => ({
          ...current,
          layers: [...(current.layers ?? []), created]
        }))
        setSelectedLayerId(created.id)
        setSelectedLayerIds([created.id])
      }
      setSelectedTarget(null)
      setSelectedTargets([])
    } catch (caught) {
      setLogoError(caught instanceof Error ? caught.message : t('Logo upload failed.'))
    } finally {
      setUploadingLogo(false)
      if (logoInputRef.current !== null) {
        logoInputRef.current.value = ''
      }
    }
  }

  const allSelected = availableTargets.length > 0 && availableTargets.every((item) => selectedTargets.includes(item))

  const toggleSelectAll = () => {
    if (document.activeElement instanceof HTMLElement) {
      document.activeElement.blur()
    }

    if (allSelected) {
      setSelectedTargets([])
      setSelectedTarget(null)

      return
    }

    setSelectedTargets(availableTargets)
    setSelectedTarget(availableTargets[availableTargets.length - 1] ?? null)
  }

  const setDesignMode = (designMode: 'shared' | 'per-role') => {
    commitConfig((current) => {
      if (designMode === 'shared' || current.designMode === 'per-role' || !current.html?.trim()) {
        return { ...current, designMode }
      }

      return {
        ...current,
        designMode,
        roles: {
          ...current.roles,
          cover: current.roles?.cover?.html?.trim()
            ? current.roles.cover
            : { html: current.html, css: current.css, layers: current.layers, slots: current.slots, slotOffsets: current.slotOffsets, slotStyles: current.slotStyles }
        }
      }
    })
    setSelectedTarget(null)
    setSelectedLayerId(null)
  }

  const copyFromCover = () => {
    const cover = config.roles?.cover
    if (!cover?.html?.trim()) return

    const allowed = new Set(roleSlots.map(({ key }) => key))
    const slots = { ...cover.slots }
    for (const key of ['category', 'headline', 'opening', 'handle', 'source'] as const) {
      if (!allowed.has(key)) slots[key] = false
    }

    patchActive(() => ({
      html: cover.html,
      css: cover.css,
      layers: cover.layers ? cover.layers.map((item) => ({ ...item })) : undefined,
      slots,
      slotOffsets: cover.slotOffsets,
      slotStyles: cover.slotStyles
    }))
  }

  const analyze = async () => {
    if (activeReference.file === null) {
      setError(t('Choose a reference image first.'))

      return
    }

    setBusy(true)
    setError(null)

    try {
      const slotPayload = config.designMode === 'per-role'
        ? {
            category: false,
            headline: false,
            opening: false,
            handle: false,
            source: false,
            ...Object.fromEntries(roleSlots.map(({ key }) => [key, activeConfig.slots[key] !== false]))
          }
        : config.slots
      const fields: Record<string, string> = { slots: JSON.stringify(slotPayload) }
      if (config.designMode === 'per-role') fields.role = activeRoleKey
      const data = await upload('/api/v1/templates/analyze', activeReference.file, fields)
      const suggested = typeof data.suggested_name === 'string' ? data.suggested_name : name
      const next = data.config as CustomTemplateConfig | undefined

      if (next === undefined) {
        throw new Error(t('The reference returned no layout.'))
      }

      setName(suggested)
      const detectedLogo = (next.layers ?? []).find((layer) => layer.type === 'logo') ?? null

      if (config.designMode === 'per-role') {
        patchActive(() => ({
          html: next.html ?? '',
          css: next.css ?? '',
          layers: next.layers ?? [],
          slots: next.slots,
          slotOffsets: next.slotOffsets ?? {},
          slotStyles: next.slotStyles ?? {}
        }))
      } else {
        commitConfig(() => ({ ...DEFAULT_CUSTOM_TEMPLATE_CONFIG, ...next, layers: next.layers ?? [] }))
      }

      if (detectedLogo !== null) {
        setSelectedTarget(null)
        setSelectedTargets([])
        setSelectedLayerId(detectedLogo.id)
        setSelectedLayerIds([detectedLogo.id])
      } else {
        setSelectedLayerId(null)
        setSelectedLayerIds([])
      }
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The reference could not be analyzed.'))
    } finally {
      setBusy(false)
    }
  }

  const refine = async () => {
    const hasLayerMode = !activeConfig.html.trim() && activeConfig.layers.length > 0
    if (instruction.trim() === '' || (!hasLayerMode && (!activeConfig.html || !activeConfig.css))) {
      setError(t('Enter an instruction and analyze a reference first.'))

      return
    }

    setRefining(true)
    setError(null)

    try {
      if (hasLayerMode) {
        let nextLayers = activeConfig.layers
        let nextSlots = activeConfig.slots

        if (activeReference.file !== null) {
          const fields: Record<string, string> = {
            layers: JSON.stringify(activeConfig.layers),
            instruction: instruction.trim(),
            slots: JSON.stringify(activeConfig.slots)
          }
          if (config.designMode === 'per-role') fields.role = activeRoleKey
          const data = await upload('/api/v1/templates/refine', activeReference.file, fields)
          if (Array.isArray(data.layers)) nextLayers = data.layers as TemplateLayer[]
          if (typeof data.slots === 'object' && data.slots !== null) nextSlots = data.slots as CustomTemplateConfig['slots']
        } else {
          const response = await contentRequest<{ data: { layers: TemplateLayer[]; slots: CustomTemplateConfig['slots'] } }>(
            'POST',
            '/api/v1/templates/refine',
            {
              layers: activeConfig.layers,
              instruction: instruction.trim(),
              slots: activeConfig.slots,
              ...(config.designMode === 'per-role' ? { role: activeRoleKey } : {})
            }
          )
          nextLayers = response.data.layers
          nextSlots = response.data.slots
        }

        patchActive((current) => ({ ...current, layers: nextLayers, slots: nextSlots }))
        setInstruction('')

        return
      }

      let html = activeConfig.html
      let css = activeConfig.css
      let slots = activeConfig.slots

      if (activeReference.file !== null) {
        const fields: Record<string, string> = {
          html: activeConfig.html,
          css: activeConfig.css,
          instruction: instruction.trim(),
          slots: JSON.stringify(activeConfig.slots)
        }
        if (config.designMode === 'per-role') fields.role = activeRoleKey
        const data = await upload('/api/v1/templates/refine', activeReference.file, fields)
        html = typeof data.html === 'string' ? data.html : html
        css = typeof data.css === 'string' ? data.css : css
        if (typeof data.slots === 'object' && data.slots !== null) {
          slots = data.slots as CustomTemplateConfig['slots']
        }
      } else {
        const response = await contentRequest<{ data: { html: string; css: string; slots: CustomTemplateConfig['slots'] } }>(
          'POST',
          '/api/v1/templates/refine',
          {
            html: activeConfig.html,
            css: activeConfig.css,
            instruction: instruction.trim(),
            slots: activeConfig.slots,
            ...(config.designMode === 'per-role' ? { role: activeRoleKey } : {})
          }
        )
        html = response.data.html
        css = response.data.css
        slots = response.data.slots
      }

      patchActive((current) => ({ ...current, html, css, slots }))
      setInstruction('')
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The template could not be refined.'))
    } finally {
      setRefining(false)
    }
  }

  const save = async () => {
    setBusy(true)
    setError(null)

    try {
      const body = { name: name.trim(), description: description.trim() || null, content_type: template?.contentType ?? 'Carousel', config }
      const isCustom = template !== null
      const response = await contentRequest<{ data: NarviaTemplate }>(
        isCustom ? 'PATCH' : 'POST',
        isCustom ? `/api/v1/templates/${template?.id}` : '/api/v1/templates',
        body
      )

      if (response.data === undefined) {
        throw new Error(t('The template could not be saved.'))
      }

      onSaved()
      router.reload()
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The template could not be saved.'))
    } finally {
      setBusy(false)
    }
  }

  const roleIndex = Math.max(0, ROLES.findIndex((item) => item.id === role))

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent closeLabel={t('Close')} className='flex h-[min(56rem,calc(100dvh-2rem))] flex-col overflow-hidden p-0 max-md:h-dvh max-md:max-h-dvh max-md:w-full max-md:max-w-none max-md:rounded-none sm:max-w-5xl'>
        <div className='border-border flex shrink-0 items-start justify-between gap-4 border-b p-4 pr-14 md:p-5 md:pr-14'>
          <div className='flex flex-col gap-1'>
            <DialogTitle className='text-xl'>{template !== null ? t('Edit template') : t('Create template')}</DialogTitle>
            <DialogDescription>{t('Upload a reference image, choose the input slots, then generate the overlay with AI Vision.')}</DialogDescription>
          </div>
          <div className='flex items-center gap-1.5'>
            {onOpenInWorkspace !== undefined && hasAnyDesign ? (
              <Button
                type='button'
                size='sm'
                variant='outline'
                onClick={() => onOpenInWorkspace({ name: name.trim() || t('Custom template'), description: description.trim(), config })}
              >
                <ArrowsOutSimpleIcon aria-hidden='true' />
                {t('Full workspace')}
              </Button>
            ) : null}
            <Button type='button' size='sm' onClick={() => void save()} disabled={busy || name.trim() === '' || pendingLogo || (template === null && !hasAnyDesign)}>
              {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
              {t('Save template')}
            </Button>
          </div>
        </div>

        <div className='border-border flex shrink-0 gap-1 border-b p-2 md:hidden'>
          <Button type='button' size='sm' variant={mobilePane === 'preview' ? 'secondary' : 'ghost'} onClick={() => setMobilePane('preview')}>{t('Preview')}</Button>
          <Button type='button' size='sm' variant={mobilePane === 'edit' ? 'secondary' : 'ghost'} onClick={() => setMobilePane('edit')}>{t('Edit')}</Button>
        </div>

        <div className='grid min-h-0 flex-1 gap-0 overflow-hidden md:grid-cols-[minmax(0,1fr)_19rem] lg:grid-cols-[minmax(0,1fr)_22rem]'>
          <div className={cn('bg-muted/40 flex min-h-[320px] flex-col items-center justify-center gap-4 overflow-auto p-4 md:flex md:p-5', mobilePane === 'edit' && 'hidden')}>
            <div className='flex w-full items-center justify-between gap-3'>
              <div role='group' aria-label={t('Canvas ratio')} className='bg-muted inline-flex items-center gap-1 rounded-full p-1'>
                {RATIOS.map((item) => (
                  <button
                    key={item}
                    type='button'
                    aria-pressed={aspect === item}
                    onClick={() => setAspect(item)}
                    className={aspect === item
                      ? 'bg-background text-foreground min-w-14 rounded-full px-3 py-1.5 text-xs font-semibold shadow-sm'
                      : 'text-muted-foreground hover:text-foreground min-w-14 rounded-full px-3 py-1.5 text-xs font-medium'}
                  >
                    {item}
                  </button>
                ))}
              </div>
              <div className='flex items-center gap-1.5'>
                {availableTargets.length > 1 ? (
                  <Button
                    type='button'
                    size='sm'
                    variant={selectedTargets.length > 1 ? 'secondary' : 'outline'}
                    onClick={toggleSelectAll}
                    className='h-8 px-2.5 text-xs'
                  >
                    {allSelected ? t('Clear') : t('Select all')}
                    {selectedTargets.length > 1 ? ` (${selectedTargets.length})` : ''}
                  </Button>
                ) : null}
                <Button type='button' size='icon-sm' variant='outline' onClick={undo} disabled={history.past.length === 0} aria-label={t('Undo')} title={t('Undo (Ctrl+Z)')}>
                  <ArrowCounterClockwiseIcon aria-hidden='true' />
                </Button>
                <Button type='button' size='icon-sm' variant='outline' onClick={redo} disabled={history.future.length === 0} aria-label={t('Redo')} title={t('Redo (Ctrl+Y)')}>
                  <ArrowClockwiseIcon aria-hidden='true' />
                </Button>
              </div>
            </div>
            <div className='relative flex min-h-0 w-full flex-1 items-center justify-center px-11 sm:px-12'>
              <TemplateSlide
                aspect={aspect}
                imageUrl={samplePhoto ? TEMPLATE_SAMPLE_PHOTO_URL : null}
                layout='custom-overlay'
                customConfig={config}
                slideIndex={roleIndex}
                slideCount={ROLES.length}
                framing={DEFAULT_FRAMING}
                category='BERITA'
                headline={sample.headline}
                opening={sample.opening}
                handle='@sample.newsroom'
                textStyle={DEFAULT_TEXT_STYLE}
                role={role}
                manualCanvas={!activeConfig.html.trim() && activeConfig.layers.length > 0}
                templateEnabled={Boolean(activeConfig.html.trim()) || activeConfig.layers.length > 0 || template !== null}
                showSource={activeConfig.slots.source !== false}
                newsSource='Sumber: Kompas.com'
                onSlotOffsetChange={(target, offset) => patchActive((current) => ({ ...current, slotOffsets: { ...current.slotOffsets, [target]: offset } }), true)}
                onSlotOffsetsChange={(updates) => patchActive((current) => ({ ...current, slotOffsets: { ...current.slotOffsets, ...updates } }), true)}
                onElementStyleChange={(target, patch) => patchActive((current) => ({ ...current, slotStyles: { ...current.slotStyles, [target]: { ...current.slotStyles?.[target], ...patch } } }), true)}
                selectedTarget={selectedTarget}
                onSelectTarget={setSelectedTarget}
                selectedTargets={selectedTargets}
                onSelectTargets={setSelectedTargets}
                onAvailableTargetsChange={setAvailableTargets}
                selectedLayerId={selectedLayerId}
                selectedLayerIds={selectedLayerIds}
                onSelectLayer={setSelectedLayerId}
                onSelectLayers={setSelectedLayerIds}
                onUpdateLayer={updateLayer}
                onUpdateLayers={updateLayersBatch}
                onDeleteLayers={deleteLayers}
                className='max-h-full w-auto shadow-lg'
              />
              <CarouselArrow
                direction='left'
                label={t('Previous slide')}
                variant='compact'
                disabled={roleIndex === 0}
                onClick={() => selectRole(ROLES[roleIndex - 1].id)}
              />
              <CarouselArrow
                direction='right'
                label={t('Next slide')}
                variant='compact'
                disabled={roleIndex >= ROLES.length - 1}
                onClick={() => selectRole(ROLES[roleIndex + 1].id)}
              />
              <span
                aria-live='polite'
                aria-atomic='true'
                className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-20 flex -translate-x-1/2 items-center rounded-full px-2 py-1.5'
              >
                <span className='sr-only'>
                  {t('Slide {current} of {total}', { current: roleIndex + 1, total: ROLES.length })}
                </span>
                <SlideDots
                  count={ROLES.length}
                  index={roleIndex}
                  onSelect={(next) => selectRole(ROLES[next].id)}
                  className='px-0.5'
                />
              </span>
            </div>
            <p className='text-muted-foreground text-xs'>
              {activeConfig.html.trim() || activeConfig.layers.length > 0
                ? t('Click to edit, Shift+click / Select all to group, or use Arrow keys to nudge.')
                : t('Upload a reference image and click Generate template.')}
            </p>
            <div className='flex items-center gap-3 text-xs'>
              <Button type='button' size='sm' variant='ghost' onClick={() => setSamplePhoto((current) => !current)}>
                {samplePhoto ? t('Synthetic backdrop') : t('Sample photo')}
              </Button>
              <span className='text-muted-foreground'>
                {t('Preview · {role} · {aspect}', {
                  role: tText(ROLES.find((item) => item.id === role)?.label ?? role),
                  aspect
                })}
              </span>
            </div>
          </div>

          <ScrollArea className={cn('min-h-0 border-l md:block', mobilePane === 'preview' && 'hidden')}>
            <div className='flex flex-col gap-4 p-3 md:p-4'>
              {error !== null ? <p role='alert' className='text-destructive text-sm'>{error}</p> : null}

              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='template-name'>{t('Name')}</Label>
                <Input id='template-name' value={name} onChange={(event) => setName(event.target.value)} maxLength={80} />
                <Label htmlFor='template-description'>{t('Description')}</Label>
                <Textarea id='template-description' value={description} onChange={(event) => setDescription(event.target.value)} maxLength={200} rows={2} />
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>{t('Design mode')}</p>
                <div className='grid grid-cols-2 gap-1 rounded-lg bg-muted p-1'>
                  <Button type='button' size='sm' variant={config.designMode === 'per-role' ? 'ghost' : 'secondary'} onClick={() => setDesignMode('shared')}>{t('Single reference')}</Button>
                  <Button type='button' size='sm' variant={config.designMode === 'per-role' ? 'secondary' : 'ghost'} onClick={() => setDesignMode('per-role')}>{t('Per-slide references')}</Button>
                </div>
                <p className='text-muted-foreground text-xs'>
                  {config.designMode === 'per-role' ? t('Each slide role keeps its own reference, layout, and slot settings.') : t('One design applies to Cover, Content, and Closing.')}
                </p>
                {config.designMode === 'per-role' ? (
                  <div className='flex flex-wrap gap-1.5'>
                    {ROLES.map((item) => {
                      const key = item.id === 'single' ? 'cover' : item.id
                      return (
                        <button key={item.id} type='button' onClick={() => selectRole(item.id)} className={`flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs ${role === item.id ? 'border-primary bg-primary text-primary-foreground' : 'border-border text-muted-foreground'}`}>
                          {tText(item.label)}
                          <span aria-hidden='true' className={hasRoleDesign(config, key) ? 'size-1.5 rounded-full bg-primary' : 'size-1.5 rounded-full bg-muted-foreground/40'} />
                        </button>
                      )
                    })}
                  </div>
                ) : null}
              </div>

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>{config.designMode === 'per-role' ? t('Reference for {role} slide', { role: tText(ROLES.find((item) => item.id === role)?.label ?? '') }) : t('Auto-fill from reference')}</p>
                <p className='text-muted-foreground text-xs'>{t('PNG, JPG, or WebP screenshot of a design.')}</p>
                <input
                  ref={referenceInput}
                  type='file'
                  accept='image/png,image/jpeg,image/webp'
                  hidden
                  onChange={(event) => {
                    const file = event.target.files?.[0] ?? null
                    setReferences((current) => ({ ...current, [referenceRole]: { file, preview: file === null ? null : URL.createObjectURL(file) } }))
                  }}
                />
                <Button type='button' size='sm' variant='outline' disabled={busy} onClick={() => referenceInput.current?.click()}>
                  <MagicWandIcon aria-hidden='true' />
                  {t('Choose reference image')}
                </Button>
                {activeReference.preview !== null ? <img src={activeReference.preview} alt={t('Reference design')} className='border-border mt-1 max-h-32 w-full rounded-md border object-contain' /> : null}
                <Button type='button' size='sm' disabled={busy || activeReference.file === null} onClick={() => void analyze()}>
                  {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <MagicWandIcon aria-hidden='true' />}
                  {t('Generate template')}
                </Button>
                {config.designMode === 'per-role' && activeRoleKey !== 'cover' && hasRoleDesign(config, 'cover') ? (
                  <Button type='button' size='sm' variant='outline' onClick={copyFromCover}>{t('Copy from Cover')}</Button>
                ) : null}
              </div>

              <div className={cn('border-border flex flex-col gap-2.5 border-t pt-4', activeLogoLayer !== null && !activeLogoLayer.src && 'border-primary/50 bg-primary/5 -mx-1 rounded-lg border p-3')}>
                <input
                  ref={logoInputRef}
                  type='file'
                  accept='image/png,image/webp,image/jpeg'
                  hidden
                  onChange={(event) => void handleLogoUpload(event.target.files?.[0] ?? null)}
                />
                {activeLogoLayer !== null && !activeLogoLayer.src ? (
                  <>
                    <p className='text-sm font-medium'>{t('Logo detected — upload required')}</p>
                    <p className='text-muted-foreground text-xs leading-4'>
                      {t('AI Vision detected a brand logo slot in this reference. Upload your logo to place it on the canvas before saving.')}
                    </p>
                    <div className='flex flex-wrap gap-1.5'>
                      <Button type='button' size='sm' disabled={uploadingLogo} onClick={() => logoInputRef.current?.click()}>
                        {uploadingLogo ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <UploadSimpleIcon aria-hidden='true' />}
                        {uploadingLogo ? t('Uploading logo…') : t('Upload logo')}
                      </Button>
                      <Button type='button' size='sm' variant='ghost' onClick={() => deleteLayers([activeLogoLayer.id])}>
                        {t('Remove logo slot')}
                      </Button>
                    </div>
                  </>
                ) : activeLogoLayer !== null && activeLogoLayer.src ? (
                  <>
                    <div className='flex items-center justify-between gap-2'>
                      <p className='text-sm font-medium'>{t('Brand logo')}</p>
                      <Button type='button' size='xs' variant='ghost' className='text-destructive' onClick={() => deleteLayers([activeLogoLayer.id])}>
                        <TrashIcon aria-hidden='true' className='size-3.5' />
                        {t('Remove')}
                      </Button>
                    </div>
                    <div className='border-border flex h-16 items-center justify-center rounded-md border p-2' style={CHECKERBOARD_STYLE}>
                      <img
                        src={activeLogoLayer.src}
                        alt={activeLogoLayer.name}
                        className='max-h-full max-w-full object-contain'
                        style={{
                          borderRadius: activeLogoLayer.borderRadius ? (activeLogoLayer.borderRadius >= 900 ? '999px' : `${Math.min(16, Math.round(activeLogoLayer.borderRadius / 4))}px`) : undefined
                        }}
                      />
                    </div>
                    <div className='grid grid-cols-3 gap-1 rounded-lg bg-muted p-1'>
                      <Button
                        type='button'
                        size='xs'
                        variant={(activeLogoLayer.borderRadius ?? 0) === 0 ? 'secondary' : 'ghost'}
                        onClick={() => updateLayer(activeLogoLayer.id, { borderRadius: 0, objectFit: 'contain' })}
                      >
                        {t('Original')}
                      </Button>
                      <Button
                        type='button'
                        size='xs'
                        variant={(activeLogoLayer.borderRadius ?? 0) > 0 && (activeLogoLayer.borderRadius ?? 0) < 900 ? 'secondary' : 'ghost'}
                        onClick={() => updateLayer(activeLogoLayer.id, { borderRadius: 24, objectFit: 'cover' })}
                      >
                        {t('Rounded')}
                      </Button>
                      <Button
                        type='button'
                        size='xs'
                        variant={(activeLogoLayer.borderRadius ?? 0) >= 900 ? 'secondary' : 'ghost'}
                        onClick={() => updateLayer(activeLogoLayer.id, { borderRadius: 999, objectFit: 'cover', height: activeLogoLayer.width })}
                      >
                        {t('Circle')}
                      </Button>
                    </div>
                    <Button type='button' size='sm' variant='outline' disabled={uploadingLogo} onClick={() => logoInputRef.current?.click()}>
                      {uploadingLogo ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <UploadSimpleIcon aria-hidden='true' />}
                      {uploadingLogo ? t('Uploading logo…') : t('Replace logo')}
                    </Button>
                  </>
                ) : (
                  <>
                    <p className='text-sm font-medium'>{t('Brand logo')}</p>
                    <p className='text-muted-foreground text-xs'>
                      {t('Optional: place your own logo on top of the generated layout.')}
                    </p>
                    <Button type='button' size='sm' variant='outline' disabled={uploadingLogo} onClick={() => logoInputRef.current?.click()}>
                      {uploadingLogo ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <UploadSimpleIcon aria-hidden='true' />}
                      {uploadingLogo ? t('Uploading logo…') : t('Upload logo')}
                    </Button>
                  </>
                )}
                {logoError !== null ? <p role='alert' className='text-destructive text-xs'>{logoError}</p> : null}
              </div>

              {activeConfig.layers.length > 0 ? (
                <TemplateLayerList
                  layers={activeConfig.layers}
                  selectedLayerIds={selectedLayerIds}
                  onSelect={(id, shiftKey) => {
                    setSelectedTarget(null)
                    setSelectedTargets([])
                    if (shiftKey) {
                      const next = selectedLayerIds.includes(id)
                        ? selectedLayerIds.filter((item) => item !== id)
                        : [...selectedLayerIds, id]
                      setSelectedLayerIds(next)
                      setSelectedLayerId(next[next.length - 1] ?? null)
                    } else {
                      setSelectedLayerId(id)
                      setSelectedLayerIds([id])
                    }
                  }}
                  onMove={moveLayer}
                  onToggleVisible={(id) => {
                    const target = activeConfig.layers.find((item) => item.id === id)
                    if (target !== undefined) updateLayer(id, { visible: !target.visible })
                  }}
                  onToggleLocked={(id) => {
                    const target = activeConfig.layers.find((item) => item.id === id)
                    if (target !== undefined) updateLayer(id, { locked: !target.locked })
                  }}
                  onDuplicate={duplicateLayerById}
                  onDelete={(id) => deleteLayers([id])}
                />
              ) : null}

              {selectedLayer !== null ? (
                <div className='border-border bg-muted/30 flex flex-col gap-3 rounded-lg border p-3'>
                  <TemplateLayerInspector
                    layer={selectedLayer}
                    aspect={aspect}
                    onUpdate={(patch, coalesce) => updateLayer(selectedLayer.id, patch, coalesce)}
                    onDuplicate={() => duplicateLayerById(selectedLayer.id)}
                    onDelete={() => deleteLayers([selectedLayer.id])}
                  />
                </div>
              ) : null}

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <div className='flex items-center justify-between gap-2'>
                  <p className='text-sm font-medium'>{t('Active slots')}</p>
                  <Button type='button' size='sm' variant='ghost' disabled={Object.keys(activeConfig.slotOffsets).length === 0} onClick={() => patchActive((current) => ({ ...current, slotOffsets: {} }))}>
                    {t('Reset positions')}
                  </Button>
                </div>
                {activeSlotDefinitions.map(({ key, label }) => (
                  <label key={key} className='flex items-center justify-between gap-2 text-xs'>
                    {tText(label)}
                    <Switch checked={activeConfig.slots[key] !== false} onCheckedChange={(checked) => patchActive((current) => ({ ...current, slots: { ...current.slots, [key]: checked } }))} />
                  </label>
                ))}
              </div>
              {selectedTarget !== null ? (
                <div className='border-border bg-muted/30 flex flex-col gap-3 rounded-lg border p-3'>
                  <div className='flex items-center justify-between gap-2'>
                    <p className='text-sm font-medium'>
                      {t('{label} color', {
                        label: selectedTarget.startsWith('ornament-')
                          ? `Ornament ${selectedTarget.replace('ornament-', '')}`
                          : tText(
                              roleSlots.find((slot) => slot.key === selectedTarget)?.label ??
                                SHARED_SLOT_LABELS[selectedTarget as keyof CustomTemplateConfig['slots']] ??
                                selectedTarget
                            )
                      })}
                    </p>
                    <Button
                      type='button'
                      size='sm'
                      variant='ghost'
                      onClick={() => patchActive((current) => {
                        const slotStyles = { ...current.slotStyles }
                        delete slotStyles[selectedTarget]

                        return { ...current, slotStyles }
                      })}
                    >
                      {t('Reset')}
                    </Button>
                  </div>
                  {(() => {
                    const style = activeConfig.slotStyles[selectedTarget] ?? {}
                    const ornament = selectedTarget === 'ornament' || selectedTarget.startsWith('ornament-')
                    const textLabel = ['headline', 'opening', 'handle', 'source'].includes(selectedTarget)
                    const hasSize = style.width != null || style.height != null || style.scale != null

                    return (
                      <div className='flex items-center justify-between gap-2 text-xs'>
                        <span className='text-muted-foreground'>
                          {ornament
                            ? `Scale ${style.scale ?? 1}`
                            : textLabel
                              ? `Width ${style.width ?? 'auto'} cqw · Height auto`
                              : `Width ${style.width ?? 'auto'} · Height ${style.height ?? 'auto'} cqw`}
                        </span>
                        <Button type='button' size='sm' variant='outline' disabled={!hasSize} onClick={() => patchActive((current) => ({ ...current, slotStyles: { ...current.slotStyles, [selectedTarget]: { ...current.slotStyles?.[selectedTarget], width: null, height: null, scale: null } } }))}>
                          {t('Reset size')}
                        </Button>
                      </div>
                    )
                  })()}

                  {(() => {
                    const style = activeConfig.slotStyles[selectedTarget] ?? {}
                    const color = style.color && /^#[0-9a-f]{6}$/i.test(style.color) ? style.color : '#ffffff'
                    const background = style.background && /^#[0-9a-f]{6}$/i.test(style.background) ? style.background : '#000000'
                    const update = (patch: { color?: string | null; background?: string | null; fontSize?: number | null }) =>
                      patchActive((current) => ({
                        ...current,
                        slotStyles: { ...current.slotStyles, [selectedTarget]: { ...current.slotStyles?.[selectedTarget], ...patch } }
                      }))

                    return (
                      <>
                        <label className='flex items-center justify-between gap-2 text-xs'>
                          {selectedTarget === 'ornament' || selectedTarget.startsWith('ornament-') ? t('Icon / accent color') : t('Text color')}
                          <span className='flex items-center gap-1'>
                            <input type='color' value={color} onChange={(event) => update({ color: event.target.value })} className='h-8 w-10 cursor-pointer rounded border-0 bg-transparent p-0' />
                            <Input className='h-8 w-30 font-mono text-xs' value={style.color ?? ''} placeholder='#FFFFFF' onChange={(event) => { if (/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/.test(event.target.value)) update({ color: event.target.value }) }} />
                          </span>
                        </label>
                        <div className='flex flex-wrap gap-1.5'>
                          {['#FFFFFF', '#000000', '#FACC15', '#1D3A8A', '#0B122A', '#EF4444'].map((swatch) => (
                            <button key={swatch} type='button' aria-label={`Use ${swatch}`} className='border-border size-5 rounded-full border' style={{ backgroundColor: swatch }} onClick={() => update({ color: swatch })} />
                          ))}
                        </div>
                        <label className='flex items-center justify-between gap-2 text-xs'>
                          {t('Background color')}
                          <span className='flex items-center gap-1'>
                            <input type='color' value={background} onChange={(event) => update({ background: event.target.value })} className='h-8 w-10 cursor-pointer rounded border-0 bg-transparent p-0' />
                            <Input className='h-8 w-30 font-mono text-xs' value={style.background ?? ''} placeholder='#000000' onChange={(event) => { if (/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/.test(event.target.value)) update({ background: event.target.value }) }} />
                          </span>
                        </label>
                        <div className='flex gap-1'>
                          <Button type='button' size='sm' variant='outline' onClick={() => update({ background: 'transparent' })}>{t('Transparent')}</Button>
                          <Button type='button' size='sm' variant='outline' onClick={() => update({ background: null })}>{t('Default')}</Button>
                        </div>
                        {['category', 'headline', 'opening', 'handle', 'source'].includes(selectedTarget) ? (
                          <label className='flex flex-col gap-1 text-xs'>
                            <span className='flex items-center justify-between gap-2'>
                              {t('Font size (pt)')}
                              <Input
                                type='number'
                                min={1}
                                max={500}
                                className='h-8 w-20 font-mono text-xs tabular-nums'
                                value={fontSizeDraft?.target === selectedTarget ? fontSizeDraft.value : String(style.fontSize ?? 48)}
                                onChange={(event) => {
                                  const raw = event.target.value
                                  setFontSizeDraft({ target: selectedTarget, value: raw })

                                  if (raw.trim() === '') return
                                  const value = Number(raw)
                                  if (Number.isFinite(value) && value > 0) {
                                    update({ fontSize: Math.max(1, Math.min(500, value)) })
                                  }
                                }}
                                onBlur={() => setFontSizeDraft(null)}
                                onKeyDown={(event) => {
                                  if (event.key === 'Enter') {
                                    event.currentTarget.blur()
                                  }
                                }}
                              />
                            </span>
                            <input
                              type='range'
                              min={8}
                              max={120}
                              value={Math.max(8, Math.min(120, style.fontSize ?? 48))}
                              onChange={(event) => {
                                setFontSizeDraft(null)
                                update({ fontSize: Number(event.target.value) })
                              }}
                              className='accent-primary w-full'
                            />
                          </label>
                        ) : null}
                      </>
                    )
                  })()}
                </div>
              ) : activeConfig.html.trim() ? (
                <p className='text-muted-foreground text-xs'>{t('Click any text, badge, or card on the preview to customize its colors.')}</p>
              ) : null}

              <div className='border-border flex flex-col gap-2 border-t pt-4'>
                <p className='text-sm font-medium'>{t('Refine with AI')}</p>
                <Textarea value={instruction} onChange={(event) => setInstruction(event.target.value)} rows={2} placeholder={t('e.g. Make the blue card taller and move the badge up')} maxLength={500} />
                <Button type='button' size='sm' variant='outline' disabled={refining || busy} onClick={() => void refine()}>
                  {refining ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <MagicWandIcon aria-hidden='true' />}
                  {t('Refine')}
                </Button>
              </div>

              <details className='border-border border-t pt-4'>
                <summary className='cursor-pointer text-sm font-medium'>{t('Advanced: Edit HTML / CSS')}</summary>
                <div className='mt-2 flex flex-col gap-2'>
                  <label className='text-muted-foreground text-xs'>HTML</label>
                  <Textarea value={activeConfig.html} onChange={(event) => patchActive((current) => ({ ...current, html: event.target.value }))} rows={6} className='font-mono text-xs' />
                  <label className='text-muted-foreground text-xs'>CSS</label>
                  <Textarea value={activeConfig.css} onChange={(event) => patchActive((current) => ({ ...current, css: event.target.value }))} rows={6} className='font-mono text-xs' />
                </div>
              </details>

            </div>
          </ScrollArea>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default TemplateBuilderDialog

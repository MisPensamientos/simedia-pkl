import { useCallback, useEffect, useMemo, useRef, useState } from 'react'

import {
  ArrowClockwiseIcon,
  ArrowCounterClockwiseIcon,
  ArrowLeftIcon,
  FrameCornersIcon,
  ImageIcon,
  MagicWandIcon,
  SpinnerGapIcon
} from '@phosphor-icons/react'
import { router } from '@inertiajs/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import CarouselArrow from '@/components/simedia/CarouselArrow'
import SlideDots from '@/components/simedia/SlideDots'
import { TemplateLayerInspector } from '@/components/simedia/templates/TemplateLayerInspector'
import { TemplateLayerList } from '@/components/simedia/templates/TemplateLayerList'
import { TemplateLayerPalette } from '@/components/simedia/templates/TemplateLayerPalette'
import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { TEMPLATE_SAMPLE_PHOTO_URL } from '@/configs/templates'
import { contentRequest } from '@/lib/content-generation'
import { TEMPLATE_FONTS, getTemplateFont } from '@/lib/template-fonts'
import {
  MANUAL_TEMPLATE_STARTERS,
  duplicateLayer,
  syncSlotsFromLayers
} from '@/lib/template-layers'
import {
  ROLE_SAMPLE_COPY,
  ROLE_SLOT_DEFINITIONS,
  hasRoleDesign,
  patchRoleTemplateConfig,
  resolveRoleTemplateConfig,
  toRoleKey
} from '@/lib/template-role-config'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'
import {
  DEFAULT_CUSTOM_TEMPLATE_CONFIG,
  type CustomTemplateConfig,
  type RoleTemplateDesign,
  type StyleTargetKey,
  type TemplateLayer
} from '@/types/template-config'
import type { WizardAspect } from '@/types/wizard'

const RATIOS: WizardAspect[] = ['4/5', '1/1', '9/16']
const SHARED_SLOT_LABELS: Record<keyof CustomTemplateConfig['slots'], string> = {
  category: 'Category',
  headline: 'Headline',
  opening: 'Opening',
  handle: 'Handle',
  source: 'Source'
}

const ROLES: { id: TemplateRole; label: string }[] = [
  { id: 'cover', label: 'Cover' },
  { id: 'content', label: 'Content' },
  { id: 'cta', label: 'Closing' }
]
const HEX_COLOR = /^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/

const initialManualConfig = (): CustomTemplateConfig => {
  const starterLayers = MANUAL_TEMPLATE_STARTERS[0].layers()

  return {
    ...DEFAULT_CUSTOM_TEMPLATE_CONFIG,
    designMode: 'shared',
    layers: starterLayers,
    slots: syncSlotsFromLayers(starterLayers, DEFAULT_CUSTOM_TEMPLATE_CONFIG.slots)
  }
}

export const TemplateManualWorkspace = ({
  template,
  initialDraft = null,
  onClose,
  onSaved
}: {
  template: NarviaTemplate | null
  initialDraft?: { name: string; description: string; config: CustomTemplateConfig } | null
  onClose: () => void
  onSaved: () => void
}) => {
  const { t, tText } = useLocale()
  const initialName = template?.name ?? initialDraft?.name ?? t('Manual template')
  const initialDescription = template?.description ?? initialDraft?.description ?? ''
  const [name, setName] = useState(initialName)
  const [description, setDescription] = useState(initialDescription)
  const [history, setHistory] = useState<{
    present: CustomTemplateConfig
    past: CustomTemplateConfig[]
    future: CustomTemplateConfig[]
  }>(() => ({
    present: template?.customConfig ?? initialDraft?.config ?? initialManualConfig(),
    past: [],
    future: []
  }))
  const config = history.present
  const dirty = history.past.length > 0 || name !== initialName || description !== initialDescription || initialDraft !== null
  const lastHistoryPush = useRef<number>(0)

  const [role, setRole] = useState<TemplateRole>('cover')
  const [aspect, setAspect] = useState<WizardAspect>('4/5')
  const [mobilePane, setMobilePane] = useState<'elements' | 'canvas' | 'properties'>('canvas')
  const [samplePhoto, setSamplePhoto] = useState(true)
  const [showSafeGuides, setShowSafeGuides] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [confirmExit, setConfirmExit] = useState(false)

  // Dynamic layer selection
  const [selectedLayerId, setSelectedLayerId] = useState<string | null>(null)
  const [selectedLayerIds, setSelectedLayerIds] = useState<string[]>([])

  // Hybrid HTML overlay target selection
  const [selectedTarget, setSelectedTarget] = useState<StyleTargetKey | null>(null)
  const [selectedTargets, setSelectedTargets] = useState<StyleTargetKey[]>([])
  const [availableTargets, setAvailableTargets] = useState<StyleTargetKey[]>([])
  const [fontSizeDraft, setFontSizeDraft] = useState<{ target: StyleTargetKey; value: string } | null>(null)

  // Hybrid AI Refine
  const [instruction, setInstruction] = useState('')
  const [refining, setRefining] = useState(false)

  const activeRoleKey = toRoleKey(role)
  const activeConfig = resolveRoleTemplateConfig(config, role)
  const sample = ROLE_SAMPLE_COPY[activeRoleKey]
  const roleSlots = ROLE_SLOT_DEFINITIONS[activeRoleKey]
  const hasHtmlOverlay = Boolean(activeConfig.html.trim())
  const isHybrid = hasHtmlOverlay && activeConfig.layers.length > 0

  const selectedLayer = useMemo(
    () => (selectedLayerId !== null ? (activeConfig.layers.find((item) => item.id === selectedLayerId) ?? null) : null),
    [activeConfig.layers, selectedLayerId]
  )

  const hasAnyDesign = config.designMode === 'per-role'
    ? (['cover', 'content', 'cta'] as const).some((item) => hasRoleDesign(config, item))
    : Boolean(config.html?.trim()) || (config.layers?.length ?? 0) > 0

  const hasPendingLogo = config.designMode === 'per-role'
    ? (['cover', 'content', 'cta'] as const).some((key) =>
        (config.roles?.[key]?.layers ?? []).some((layer) => layer.type === 'logo' && layer.visible && (!layer.src || layer.src.trim() === ''))
      )
    : (config.layers ?? []).some((layer) => layer.type === 'logo' && layer.visible && (!layer.src || layer.src.trim() === ''))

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

  const patchActive = useCallback(
    (updater: (current: RoleTemplateDesign) => RoleTemplateDesign, coalesce = false) => {
      commitConfig((current) => patchRoleTemplateConfig(current, activeRoleKey, updater), coalesce)
    },
    [commitConfig, activeRoleKey]
  )

  const patchLayers = useCallback(
    (updater: (layers: TemplateLayer[]) => TemplateLayer[], coalesce = false) => {
      patchActive((current) => {
        const nextLayers = updater(current.layers ?? [])

        return {
          ...current,
          layers: nextLayers,
          ...(!current.html?.trim()
            ? { slots: syncSlotsFromLayers(nextLayers, config.slots) }
            : {})
        }
      }, coalesce)
    },
    [patchActive, config.slots]
  )

  const addLayer = useCallback(
    (layer: TemplateLayer) => {
      patchLayers((layers) => (layer.type === 'scrim' ? [layer, ...layers] : [...layers, layer]))
      setSelectedTarget(null)
      setSelectedTargets([])
      setSelectedLayerId(layer.id)
      setSelectedLayerIds([layer.id])
      setMobilePane('canvas')
    },
    [patchLayers]
  )

  const updateLayer = useCallback(
    (id: string, patch: Partial<TemplateLayer>, coalesce = false) => {
      patchLayers(
        (layers) => layers.map((item) => (item.id === id ? { ...item, ...patch } : item)),
        coalesce
      )
    },
    [patchLayers]
  )

  const updateLayersBatch = useCallback(
    (updates: Record<string, Partial<TemplateLayer>>, coalesce = false) => {
      patchLayers(
        (layers) => layers.map((item) => (updates[item.id] !== undefined ? { ...item, ...updates[item.id] } : item)),
        coalesce
      )
    },
    [patchLayers]
  )

  const deleteLayers = useCallback(
    (ids: string[]) => {
      const idSet = new Set(ids)
      patchLayers((layers) => layers.filter((item) => !idSet.has(item.id)))
      setSelectedLayerId((current) => (current !== null && idSet.has(current) ? null : current))
      setSelectedLayerIds((current) => current.filter((item) => !idSet.has(item)))
    },
    [patchLayers]
  )

  const duplicateLayerById = useCallback(
    (id: string) => {
      const source = activeConfig.layers.find((item) => item.id === id)
      if (source === undefined) return
      const copy = duplicateLayer(source)
      patchLayers((layers) => {
        const idx = layers.findIndex((item) => item.id === id)
        if (idx === -1) return [...layers, copy]

        return [...layers.slice(0, idx + 1), copy, ...layers.slice(idx + 1)]
      })
      setSelectedLayerId(copy.id)
      setSelectedLayerIds([copy.id])
    },
    [activeConfig.layers, patchLayers]
  )

  const moveLayer = useCallback(
    (id: string, direction: 'up' | 'down') => {
      patchLayers((layers) => {
        const index = layers.findIndex((item) => item.id === id)
        if (index === -1) return layers
        // "up" in the visual list means higher z-index (towards end of array)
        const targetIndex = direction === 'up' ? index + 1 : index - 1
        if (targetIndex < 0 || targetIndex >= layers.length) return layers

        const next = [...layers]
        const [moved] = next.splice(index, 1)
        next.splice(targetIndex, 0, moved)

        return next
      })
    },
    [patchLayers]
  )

  const applyStarter = useCallback(
    (starterLayers: TemplateLayer[]) => {
      patchLayers(() => starterLayers)
      setSelectedLayerId(null)
      setSelectedLayerIds([])
      setMobilePane('canvas')
    },
    [patchLayers]
  )

  const selectRole = (next: TemplateRole) => {
    setRole(next)
    setSelectedLayerId(null)
    setSelectedLayerIds([])
    setSelectedTarget(null)
    setSelectedTargets([])
  }

  const setDesignMode = (designMode: 'shared' | 'per-role') => {
    commitConfig((current) => {
      if (designMode === 'shared' || current.designMode === 'per-role') {
        return { ...current, designMode }
      }

      const coverHasDesign = Boolean(current.roles?.cover?.html?.trim()) || (current.roles?.cover?.layers?.length ?? 0) > 0

      return {
        ...current,
        designMode,
        roles: {
          ...current.roles,
          cover: coverHasDesign
            ? current.roles?.cover
            : {
                html: current.html,
                css: current.css,
                layers: current.layers,
                slots: current.slots,
                slotOffsets: current.slotOffsets,
                slotStyles: current.slotStyles
              }
        }
      }
    })
    setSelectedLayerId(null)
    setSelectedLayerIds([])
    setSelectedTarget(null)
  }

  const copyFromCover = () => {
    const cover = config.roles?.cover
    if (!cover) return

    patchActive(() => ({
      html: cover.html,
      css: cover.css,
      layers: cover.layers ? cover.layers.map((item) => ({ ...item })) : undefined,
      slots: cover.slots,
      slotOffsets: cover.slotOffsets,
      slotStyles: cover.slotStyles
    }))
  }

  const refine = async () => {
    if (instruction.trim() === '' || !activeConfig.html || !activeConfig.css) {
      setError(t('Enter an instruction first.'))

      return
    }

    setRefining(true)
    setError(null)

    try {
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
      patchActive((current) => ({ ...current, html: response.data.html, css: response.data.css, slots: response.data.slots }))
      setInstruction('')
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The template could not be refined.'))
    } finally {
      setRefining(false)
    }
  }

  const save = useCallback(async () => {
    if (name.trim() === '' || !hasAnyDesign) return

    setBusy(true)
    setError(null)

    try {
      const normalizedConfig: CustomTemplateConfig =
        !config.html?.trim() && (config.layers?.length ?? 0) > 0 && config.designMode !== 'per-role'
          ? { ...config, slots: syncSlotsFromLayers(config.layers ?? [], config.slots) }
          : config

      const body = {
        name: name.trim(),
        description: description.trim() || null,
        content_type: template?.contentType ?? 'Carousel',
        config: normalizedConfig
      }
      const isExisting = template !== null
      const response = await contentRequest<{ data: NarviaTemplate }>(
        isExisting ? 'PATCH' : 'POST',
        isExisting ? `/api/v1/templates/${template.id}` : '/api/v1/templates',
        body
      )

      if (response.data === undefined) {
        throw new Error(t('The template could not be saved.'))
      }

      toast.success(isExisting ? t('Template updated.') : t('Template created.'))
      onSaved()
      router.reload()
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The template could not be saved.'))
    } finally {
      setBusy(false)
    }
  }, [name, description, template, config, hasAnyDesign, onSaved, t])

  // Global workspace shortcuts: Ctrl+Z, Ctrl+Y, Ctrl+D, Ctrl+S
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      const inInput = target !== null && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)

      if (!(event.ctrlKey || event.metaKey)) return
      const key = event.key.toLowerCase()

      if (key === 's') {
        event.preventDefault()
        void save()

        return
      }

      if (inInput) return

      if (key === 'z' && !event.shiftKey) {
        event.preventDefault()
        undo()
      } else if (key === 'y' || (key === 'z' && event.shiftKey)) {
        event.preventDefault()
        redo()
      } else if (key === 'd' && selectedLayerId !== null) {
        event.preventDefault()
        duplicateLayerById(selectedLayerId)
      }
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [undo, redo, save, selectedLayerId, duplicateLayerById])

  const requestClose = () => {
    if (dirty && !busy) {
      setConfirmExit(true)

      return
    }

    onClose()
  }

  const roleIndex = Math.max(0, ROLES.findIndex((item) => item.id === role))
  const activeSlotDefinitions = config.designMode === 'per-role'
    ? roleSlots
    : (Object.keys(config.slots) as (keyof CustomTemplateConfig['slots'])[]).map((key) => ({
        key,
        label: SHARED_SLOT_LABELS[key]
      }))

  const allHtmlSelected = availableTargets.length > 0 && availableTargets.every((item) => selectedTargets.includes(item))

  return (
    <div
      role='region'
      aria-label={t('Template editor workspace')}
      className='bg-background fixed inset-0 z-50 flex h-dvh w-screen flex-col overflow-hidden'
    >
      {/* Studio Top Bar */}
      <header className='border-border bg-card flex h-14 shrink-0 items-center justify-between gap-2 border-b px-3 md:px-4'>
        <div className='flex min-w-0 items-center gap-2 md:gap-3'>
          <Button type='button' size='sm' variant='ghost' onClick={requestClose} className='shrink-0 gap-1.5 px-2'>
            <ArrowLeftIcon aria-hidden='true' className='size-4' />
            <span className='hidden sm:inline'>{t('Templates')}</span>
          </Button>
          <span aria-hidden='true' className='bg-border hidden h-5 w-px sm:block' />
          <Input
            aria-label={t('Template name')}
            value={name}
            maxLength={80}
            onChange={(event) => setName(event.target.value)}
            placeholder={t('Template name')}
            className='h-8 w-36 text-sm font-medium sm:w-52 md:w-64'
          />
          <Badge variant='outline' className='hidden shrink-0 text-[10px] uppercase lg:inline-flex'>
            {isHybrid ? t('Hybrid') : hasHtmlOverlay ? t('AI / HTML') : t('Manual')}
          </Badge>
        </div>

        {/* Center Design Mode & Slide Role Switcher (desktop) */}
        <div className='hidden items-center gap-2 lg:flex'>
          <div className='bg-muted inline-flex items-center gap-1 rounded-lg p-0.5'>
            <Button
              type='button'
              size='xs'
              variant={config.designMode === 'per-role' ? 'ghost' : 'secondary'}
              onClick={() => setDesignMode('shared')}
            >
              {t('Shared')}
            </Button>
            <Button
              type='button'
              size='xs'
              variant={config.designMode === 'per-role' ? 'secondary' : 'ghost'}
              onClick={() => setDesignMode('per-role')}
            >
              {t('Per-slide')}
            </Button>
          </div>
          <div role='group' aria-label={t('Slide role')} className='flex items-center gap-1'>
            {ROLES.map((item) => {
              const key = toRoleKey(item.id)
              const active = role === item.id

              return (
                <button
                  key={item.id}
                  type='button'
                  aria-pressed={active}
                  onClick={() => selectRole(item.id)}
                  className={cn(
                    'flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                    active
                      ? 'border-primary bg-primary text-primary-foreground'
                      : 'border-border text-muted-foreground hover:text-foreground'
                  )}
                >
                  {tText(item.label)}
                  {config.designMode === 'per-role' ? (
                    <span
                      aria-hidden='true'
                      className={cn('size-1.5 rounded-full', hasRoleDesign(config, key) ? 'bg-brand' : 'bg-muted-foreground/40')}
                    />
                  ) : null}
                </button>
              )
            })}
          </div>
        </div>

        {/* Right Actions */}
        <div className='flex shrink-0 items-center gap-1.5'>
          <Button
            type='button'
            size='icon-sm'
            variant='outline'
            onClick={undo}
            disabled={history.past.length === 0}
            aria-label={t('Undo')}
            title={t('Undo (Ctrl+Z)')}
          >
            <ArrowCounterClockwiseIcon aria-hidden='true' />
          </Button>
          <Button
            type='button'
            size='icon-sm'
            variant='outline'
            onClick={redo}
            disabled={history.future.length === 0}
            aria-label={t('Redo')}
            title={t('Redo (Ctrl+Y)')}
          >
            <ArrowClockwiseIcon aria-hidden='true' />
          </Button>
          <Button
            type='button'
            size='sm'
            disabled={busy || name.trim() === '' || !hasAnyDesign || hasPendingLogo}
            onClick={() => void save()}
          >
            {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
            {t('Save template')}
          </Button>
        </div>
      </header>

      {/* Error Banner */}
      {error !== null ? (
        <div role='alert' className='border-destructive/40 bg-destructive/10 text-destructive flex items-center justify-between gap-2 border-b px-4 py-2 text-xs'>
          <span>{error}</span>
          <Button type='button' size='xs' variant='ghost' onClick={() => setError(null)}>
            {t('Dismiss')}
          </Button>
        </div>
      ) : null}

      {/* Mobile Pane Switcher */}
      <div className='border-border bg-card grid shrink-0 grid-cols-3 gap-1 border-b p-1.5 md:hidden'>
        <Button type='button' size='sm' variant={mobilePane === 'elements' ? 'secondary' : 'ghost'} onClick={() => setMobilePane('elements')}>
          {t('Elements')}
        </Button>
        <Button type='button' size='sm' variant={mobilePane === 'canvas' ? 'secondary' : 'ghost'} onClick={() => setMobilePane('canvas')}>
          {t('Canvas')}
        </Button>
        <Button type='button' size='sm' variant={mobilePane === 'properties' ? 'secondary' : 'ghost'} onClick={() => setMobilePane('properties')}>
          {t('Properties')}
        </Button>
      </div>

      {/* Main 3-Column Studio */}
      <div className='grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] overflow-hidden md:grid-cols-[17.5rem_minmax(0,1fr)_19rem] xl:grid-cols-[19rem_minmax(0,1fr)_22rem]'>
        {/* Left Panel: Elements & Layers */}
        <aside className={cn('border-border bg-card min-h-0 w-full min-w-0 max-w-full overflow-hidden md:block md:border-r', mobilePane !== 'elements' && 'hidden')}>
          <ScrollArea className='h-full w-full max-w-full'>
            <div className='flex w-full min-w-0 max-w-full flex-col gap-4 p-3.5'>
              <TemplateLayerPalette
                layers={activeConfig.layers}
                hasHtmlOverlay={hasHtmlOverlay}
                onAddLayer={addLayer}
                onApplyStarter={applyStarter}
              />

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

              {hasHtmlOverlay && availableTargets.length > 0 ? (
                <div className='border-border flex flex-col gap-1.5 border-t pt-4'>
                  <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Base template parts')}</p>
                  <div className='flex flex-col gap-1'>
                    {availableTargets.map((target) => {
                      const active = selectedTargets.includes(target)

                      return (
                        <button
                          key={target}
                          type='button'
                          onClick={() => {
                            setSelectedLayerId(null)
                            setSelectedLayerIds([])
                            setSelectedTarget(target)
                            setSelectedTargets([target])
                          }}
                          className={cn(
                            'rounded-md border px-2.5 py-1.5 text-left text-xs capitalize transition-colors',
                            active ? 'border-primary/50 bg-accent text-foreground font-medium' : 'border-transparent hover:bg-muted/60 text-muted-foreground'
                          )}
                        >
                          {target.startsWith('ornament-') ? `Ornament ${target.replace('ornament-', '')}` : target}
                        </button>
                      )
                    })}
                  </div>
                </div>
              ) : null}
            </div>
          </ScrollArea>
        </aside>

        {/* Center Stage: Live 1080px Scaled Canvas */}
        <main className={cn('bg-muted/40 flex min-h-0 w-full min-w-0 max-w-full flex-col items-center justify-between gap-3 overflow-hidden p-3 md:flex md:p-5', mobilePane !== 'canvas' && 'hidden')}>
          {/* Canvas Toolbar */}
          <div className='flex w-full flex-wrap items-center justify-between gap-2'>
            <div role='group' aria-label={t('Canvas ratio')} className='bg-muted inline-flex items-center gap-1 rounded-full p-1'>
              {RATIOS.map((item) => (
                <button
                  key={item}
                  type='button'
                  aria-pressed={aspect === item}
                  onClick={() => setAspect(item)}
                  className={
                    aspect === item
                      ? 'bg-background text-foreground min-w-12 rounded-full px-2.5 py-1 text-xs font-semibold shadow-sm'
                      : 'text-muted-foreground hover:text-foreground min-w-12 rounded-full px-2.5 py-1 text-xs font-medium'
                  }
                >
                  {item}
                </button>
              ))}
            </div>

            <div className='flex flex-wrap items-center gap-1.5'>
              <Button
                type='button'
                size='sm'
                variant={showSafeGuides ? 'secondary' : 'outline'}
                onClick={() => setShowSafeGuides((open) => !open)}
                className='h-8 gap-1.5 px-2.5 text-xs'
              >
                <FrameCornersIcon aria-hidden='true' className='size-3.5' />
                {t('Safe guides')}
              </Button>
              <Button
                type='button'
                size='sm'
                variant='outline'
                onClick={() => setSamplePhoto((current) => !current)}
                className='h-8 gap-1.5 px-2.5 text-xs'
              >
                <ImageIcon aria-hidden='true' className='size-3.5' />
                {samplePhoto ? t('Synthetic backdrop') : t('Sample photo')}
              </Button>
              {hasHtmlOverlay && availableTargets.length > 1 ? (
                <Button
                  type='button'
                  size='sm'
                  variant={selectedTargets.length > 1 ? 'secondary' : 'outline'}
                  onClick={() => {
                    setSelectedLayerId(null)
                    setSelectedLayerIds([])
                    if (allHtmlSelected) {
                      setSelectedTargets([])
                      setSelectedTarget(null)
                    } else {
                      setSelectedTargets(availableTargets)
                      setSelectedTarget(availableTargets[availableTargets.length - 1] ?? null)
                    }
                  }}
                  className='h-8 px-2.5 text-xs'
                >
                  {allHtmlSelected ? t('Clear') : t('Select all')}
                </Button>
              ) : null}
            </div>
          </div>

          {/* Canvas Frame */}
          <div className='relative flex min-h-0 w-full flex-1 items-center justify-center px-11 sm:px-12'>
            <TemplateSlide
              aspect={aspect}
              imageUrl={samplePhoto ? TEMPLATE_SAMPLE_PHOTO_URL : null}
              layout='custom-overlay'
              customConfig={config}
              manualCanvas={!hasHtmlOverlay}
              showSafeGuides={showSafeGuides}
              slideIndex={roleIndex}
              slideCount={ROLES.length}
              framing={DEFAULT_FRAMING}
              category='BERITA'
              headline={sample.headline}
              opening={sample.opening}
              handle='@sample.newsroom'
              textStyle={DEFAULT_TEXT_STYLE}
              role={role}
              templateEnabled
              showSource={activeConfig.slots.source !== false}
              newsSource='Sumber: Kompas.com'
              selectedLayerId={selectedLayerId}
              selectedLayerIds={selectedLayerIds}
              onSelectLayer={setSelectedLayerId}
              onSelectLayers={setSelectedLayerIds}
              onUpdateLayer={updateLayer}
              onUpdateLayers={updateLayersBatch}
              onDeleteLayers={deleteLayers}
              onSlotOffsetChange={
                hasHtmlOverlay
                  ? (target, offset) =>
                      patchActive((current) => ({ ...current, slotOffsets: { ...current.slotOffsets, [target]: offset } }), true)
                  : undefined
              }
              onSlotOffsetsChange={
                hasHtmlOverlay
                  ? (updates) =>
                      patchActive((current) => ({ ...current, slotOffsets: { ...current.slotOffsets, ...updates } }), true)
                  : undefined
              }
              onElementStyleChange={
                hasHtmlOverlay
                  ? (target, patch) =>
                      patchActive(
                        (current) => ({
                          ...current,
                          slotStyles: { ...current.slotStyles, [target]: { ...current.slotStyles?.[target], ...patch } }
                        }),
                        true
                      )
                  : undefined
              }
              selectedTarget={selectedTarget}
              onSelectTarget={setSelectedTarget}
              selectedTargets={selectedTargets}
              onSelectTargets={setSelectedTargets}
              onAvailableTargetsChange={setAvailableTargets}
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
              className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-30 flex -translate-x-1/2 items-center rounded-full px-2 py-1.5'
            >
              <span className='sr-only'>
                {t('Slide {current} of {total}', { current: roleIndex + 1, total: ROLES.length })}
              </span>
              <SlideDots count={ROLES.length} index={roleIndex} onSelect={(next) => selectRole(ROLES[next].id)} className='px-0.5' />
            </span>
          </div>

          <p className='text-muted-foreground text-center text-xs'>
            {t('Drag elements on canvas, hold Alt to disable snap, use Arrow keys to nudge, or Delete to remove.')}
          </p>
        </main>

        {/* Right Panel: Contextual Properties Inspector */}
        <aside className={cn('border-border bg-card min-h-0 w-full min-w-0 max-w-full overflow-hidden md:block md:border-l', mobilePane !== 'properties' && 'hidden')}>
          <ScrollArea className='h-full w-full max-w-full'>
            <div className='flex w-full min-w-0 max-w-full flex-col gap-4 p-3.5'>
              {selectedLayer !== null ? (
                <TemplateLayerInspector
                  layer={selectedLayer}
                  aspect={aspect}
                  onUpdate={(patch, coalesce) => updateLayer(selectedLayer.id, patch, coalesce)}
                  onDuplicate={() => duplicateLayerById(selectedLayer.id)}
                  onDelete={() => deleteLayers([selectedLayer.id])}
                />
              ) : selectedTarget !== null && hasHtmlOverlay ? (
                <div className='flex flex-col gap-3'>
                  <div className='flex items-center justify-between gap-2'>
                    <p className='text-sm font-medium capitalize'>
                      {selectedTarget.startsWith('ornament-')
                        ? `Ornament ${selectedTarget.replace('ornament-', '')}`
                        : (roleSlots.find((slot) => slot.key === selectedTarget)?.label ?? selectedTarget)}
                    </p>
                    <Button
                      type='button'
                      size='sm'
                      variant='ghost'
                      onClick={() =>
                        patchActive((current) => {
                          const slotStyles = { ...current.slotStyles }
                          delete slotStyles[selectedTarget]

                          return { ...current, slotStyles }
                        })
                      }
                    >
                      {t('Reset')}
                    </Button>
                  </div>
                  {(() => {
                    const style = activeConfig.slotStyles[selectedTarget] ?? {}
                    const color = style.color && /^#[0-9a-f]{6}$/i.test(style.color) ? style.color : '#ffffff'
                    const background = style.background && /^#[0-9a-f]{6}$/i.test(style.background) ? style.background : '#000000'
                    const updateStyle = (patch: { color?: string | null; background?: string | null; fontFamily?: string | null; fontSize?: number | null }) =>
                      patchActive(
                        (current) => ({
                          ...current,
                          slotStyles: { ...current.slotStyles, [selectedTarget]: { ...current.slotStyles?.[selectedTarget], ...patch } }
                        }),
                        true
                      )

                    return (
                      <>
                        <label className='flex items-center justify-between gap-2 text-xs'>
                          <span>{t('Text color')}</span>
                          <span className='flex items-center gap-1'>
                            <input type='color' value={color} onChange={(event) => updateStyle({ color: event.target.value })} className='h-8 w-9 cursor-pointer rounded border-0 bg-transparent p-0' />
                            <Input
                              className='h-8 w-30 font-mono text-xs'
                              value={style.color ?? ''}
                              placeholder='#FFFFFF'
                              onChange={(event) => {
                                if (HEX_COLOR.test(event.target.value)) updateStyle({ color: event.target.value })
                              }}
                            />
                          </span>
                        </label>
                        <label className='flex items-center justify-between gap-2 text-xs'>
                          <span>{t('Background')}</span>
                          <span className='flex items-center gap-1'>
                            <input type='color' value={background} onChange={(event) => updateStyle({ background: event.target.value })} className='h-8 w-9 cursor-pointer rounded border-0 bg-transparent p-0' />
                            <Input
                              className='h-8 w-30 font-mono text-xs'
                              value={style.background ?? ''}
                              placeholder='#000000'
                              onChange={(event) => {
                                if (HEX_COLOR.test(event.target.value)) updateStyle({ background: event.target.value })
                              }}
                            />
                          </span>
                        </label>
                        <div className='flex gap-1'>
                          <Button type='button' size='xs' variant='outline' onClick={() => updateStyle({ background: 'transparent' })}>{t('Transparent')}</Button>
                          <Button type='button' size='xs' variant='outline' onClick={() => updateStyle({ background: null })}>{t('Default')}</Button>
                        </div>
                        {['category', 'headline', 'opening', 'handle', 'source'].includes(selectedTarget) ? (
                          <>
                            <div className='flex flex-col gap-1 text-xs'>
                              <span className='text-muted-foreground text-[11px]'>{t('Font family')}</span>
                              <Select
                                value={style.fontFamily ?? 'inherit'}
                                onValueChange={(value) => updateStyle({ fontFamily: !value || value === 'inherit' ? null : value })}
                              >
                                <SelectTrigger size='sm' className='w-full text-xs' aria-label={t('Font family')}>
                                  <SelectValue>
                                    {(() => {
                                      const selectedFont = getTemplateFont(style.fontFamily)

                                      return selectedFont !== null ? (
                                        <span style={{ fontFamily: selectedFont.css }}>{selectedFont.label}</span>
                                      ) : (
                                        t('Inherit template')
                                      )
                                    })()}
                                  </SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                  <SelectItem value='inherit'>{t('Inherit template')}</SelectItem>
                                  {TEMPLATE_FONTS.map((font) => (
                                    <SelectItem key={font.id} value={font.id}>
                                      <span style={{ fontFamily: font.css }}>{font.label}</span>
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                            </div>
                            <label className='flex flex-col gap-1 text-xs'>
                              <span className='flex items-center justify-between gap-2'>
                                <span>{t('Font size (pt)')}</span>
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
                                    const val = Number(raw)
                                    if (Number.isFinite(val) && val > 0) updateStyle({ fontSize: Math.max(1, Math.min(500, val)) })
                                  }}
                                  onBlur={() => setFontSizeDraft(null)}
                                />
                              </span>
                              <input
                                type='range'
                                min={8}
                                max={120}
                                value={Math.max(8, Math.min(120, style.fontSize ?? 48))}
                                onChange={(event) => {
                                  setFontSizeDraft(null)
                                  updateStyle({ fontSize: Number(event.target.value) })
                                }}
                                className='accent-primary w-full'
                              />
                            </label>
                          </>
                        ) : null}
                      </>
                    )
                  })()}
                </div>
              ) : (
                <div className='flex flex-col gap-4'>
                  <div className='flex flex-col gap-2'>
                    <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Template details')}</p>
                    <Label htmlFor='workspace-description' className='text-xs'>{t('Description')}</Label>
                    <Textarea
                      id='workspace-description'
                      value={description}
                      onChange={(event) => setDescription(event.target.value)}
                      maxLength={200}
                      rows={3}
                      placeholder={t('Describe when your team should use this template.')}
                      className='text-xs'
                    />
                    <div className='mt-1 flex flex-col gap-1 text-xs'>
                      <Label className='text-xs'>{t('Template font')}</Label>
                      <Select
                        value={config.fontFamily ?? 'default'}
                        onValueChange={(value) =>
                          commitConfig((current) => ({
                            ...current,
                            fontFamily: !value || value === 'default' ? null : value
                          }))
                        }
                      >
                        <SelectTrigger size='sm' className='w-full text-xs' aria-label={t('Template font')}>
                          <SelectValue>
                            {(() => {
                              const selectedFont = getTemplateFont(config.fontFamily)

                              return selectedFont !== null ? (
                                <span style={{ fontFamily: selectedFont.css }}>{selectedFont.label}</span>
                              ) : (
                                t('Default (Archivo)')
                              )
                            })()}
                          </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value='default'>{t('Default (Archivo)')}</SelectItem>
                          {TEMPLATE_FONTS.map((font) => (
                            <SelectItem key={font.id} value={font.id}>
                              <span style={{ fontFamily: font.css }}>{font.label}</span>
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  </div>

                  <div className='border-border flex flex-col gap-2 border-t pt-4 lg:hidden'>
                    <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Design mode')}</p>
                    <div className='grid grid-cols-2 gap-1 rounded-lg bg-muted p-1'>
                      <Button type='button' size='xs' variant={config.designMode === 'per-role' ? 'ghost' : 'secondary'} onClick={() => setDesignMode('shared')}>
                        {t('Shared')}
                      </Button>
                      <Button type='button' size='xs' variant={config.designMode === 'per-role' ? 'secondary' : 'ghost'} onClick={() => setDesignMode('per-role')}>
                        {t('Per-slide')}
                      </Button>
                    </div>
                  </div>

                  {config.designMode === 'per-role' && activeRoleKey !== 'cover' && hasRoleDesign(config, 'cover') ? (
                    <Button type='button' size='sm' variant='outline' onClick={copyFromCover}>
                      {t('Copy from Cover')}
                    </Button>
                  ) : null}

                  {hasHtmlOverlay ? (
                    <>
                      <div className='border-border flex flex-col gap-2 border-t pt-4'>
                        <div className='flex items-center justify-between gap-2'>
                          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Active slots')}</p>
                          <Button
                            type='button'
                            size='xs'
                            variant='ghost'
                            disabled={Object.keys(activeConfig.slotOffsets).length === 0}
                            onClick={() => patchActive((current) => ({ ...current, slotOffsets: {} }))}
                          >
                            {t('Reset positions')}
                          </Button>
                        </div>
                        {activeSlotDefinitions.map(({ key, label }) => (
                          <label key={key} className='flex items-center justify-between gap-2 text-xs capitalize'>
                            <span>{tText(label)}</span>
                            <Switch
                              checked={activeConfig.slots[key] !== false}
                              onCheckedChange={(checked) =>
                                patchActive((current) => ({ ...current, slots: { ...current.slots, [key]: checked } }))
                              }
                            />
                          </label>
                        ))}
                      </div>

                      <div className='border-border flex flex-col gap-2 border-t pt-4'>
                        <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Refine with AI')}</p>
                        <Textarea
                          value={instruction}
                          onChange={(event) => setInstruction(event.target.value)}
                          rows={2}
                          placeholder={t('e.g. Make the blue card taller and move the badge up')}
                          maxLength={500}
                          className='text-xs'
                        />
                        <Button type='button' size='sm' variant='outline' disabled={refining || busy} onClick={() => void refine()}>
                          {refining ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <MagicWandIcon aria-hidden='true' />}
                          {t('Refine')}
                        </Button>
                      </div>

                      <details className='border-border border-t pt-4'>
                        <summary className='cursor-pointer text-xs font-medium'>{t('Advanced: Edit HTML / CSS')}</summary>
                        <div className='mt-2 flex flex-col gap-2'>
                          <label className='text-muted-foreground text-[11px]'>HTML</label>
                          <Textarea
                            value={activeConfig.html}
                            onChange={(event) => patchActive((current) => ({ ...current, html: event.target.value }))}
                            rows={6}
                            className='font-mono text-xs'
                          />
                          <label className='text-muted-foreground text-[11px]'>CSS</label>
                          <Textarea
                            value={activeConfig.css}
                            onChange={(event) => patchActive((current) => ({ ...current, css: event.target.value }))}
                            rows={6}
                            className='font-mono text-xs'
                          />
                        </div>
                      </details>
                    </>
                  ) : (
                    <p className='border-border text-muted-foreground rounded-lg border border-dashed p-3 text-xs leading-5'>
                      {t('Select any layer on the canvas or layer list to customize its position, typography, colors, or logo settings.')}
                    </p>
                  )}
                </div>
              )}
            </div>
          </ScrollArea>
        </aside>
      </div>

      {/* Unsaved Changes Confirmation */}
      <Dialog open={confirmExit} onOpenChange={setConfirmExit}>
        <DialogContent closeLabel={t('Close')}>
          <DialogHeader>
            <DialogTitle>{t('Discard unsaved template changes?')}</DialogTitle>
            <DialogDescription>
              {t('You have unsaved edits in this template workspace. Leaving now will discard them.')}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type='button' variant='outline' onClick={() => setConfirmExit(false)}>
              {t('Keep editing')}
            </Button>
            <Button type='button' variant='destructive' onClick={onClose}>
              {t('Discard changes')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}

export default TemplateManualWorkspace

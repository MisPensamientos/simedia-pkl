import { useRef, useState } from 'react'

import {
  CircleIcon,
  GradientIcon,
  ImageIcon,
  LayoutIcon,
  LineSegmentsIcon,
  MinusIcon,
  SpinnerGapIcon,
  SquareIcon,
  TextboxIcon,
  TextTIcon,
  UploadSimpleIcon,
  WaveSineIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { apiHeaders } from '@/lib/http'
import {
  MANUAL_TEMPLATE_STARTERS,
  createLogoLayer,
  createScrimLayer,
  createShapeLayer,
  createSlotLayer,
  createTextLayer
} from '@/lib/template-layers'
import type { SlotKey, TemplateLayer } from '@/types/template-config'

const SLOT_ITEMS: { key: SlotKey; label: string }[] = [
  { key: 'category', label: 'Category' },
  { key: 'headline', label: 'Headline' },
  { key: 'opening', label: 'Opening text' },
  { key: 'handle', label: 'Handle' },
  { key: 'source', label: 'Source' }
]

export const uploadTemplateLogoAsset = async (
  file: File
): Promise<{ url: string; width: number | null; height: number | null }> => {
  const body = new FormData()
  body.append('file', file)

  const response = await fetch('/api/v1/templates/assets', {
    method: 'POST',
    headers: apiHeaders(false),
    body
  })

  const payload = (await response.json().catch(() => null)) as {
    data?: { url?: string; width?: number; height?: number }
    message?: string
  } | null

  if (!response.ok || typeof payload?.data?.url !== 'string') {
    throw new Error(payload?.message ?? `Logo upload failed (HTTP ${response.status}).`)
  }

  return {
    url: payload.data.url,
    width: typeof payload.data.width === 'number' ? payload.data.width : null,
    height: typeof payload.data.height === 'number' ? payload.data.height : null
  }
}

export const TemplateLayerPalette = ({
  layers,
  hasHtmlOverlay,
  onAddLayer,
  onApplyStarter
}: {
  layers: TemplateLayer[]
  hasHtmlOverlay: boolean
  onAddLayer: (layer: TemplateLayer) => void
  onApplyStarter: (layers: TemplateLayer[]) => void
}) => {
  const { t, tText } = useLocale()
  const logoInputRef = useRef<HTMLInputElement>(null)
  const [uploading, setUploading] = useState(false)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const [showStarters, setShowStarters] = useState(false)

  const activeSlots = new Set(
    layers
      .filter((layer) => layer.type === 'slot' && layer.slotKey !== undefined)
      .map((layer) => layer.slotKey as SlotKey)
  )

  const handleLogoFile = async (file: File | null) => {
    if (file === null) return
    setUploading(true)
    setUploadError(null)

    try {
      const asset = await uploadTemplateLogoAsset(file)
      const baseName = file.name.replace(/\.[^.]+$/, '').trim() || 'Brand logo'
      onAddLayer(
        createLogoLayer({
          src: asset.url,
          naturalWidth: asset.width,
          naturalHeight: asset.height,
          name: baseName.slice(0, 48)
        })
      )
    } catch (caught) {
      setUploadError(caught instanceof Error ? caught.message : t('Logo upload failed.'))
    } finally {
      setUploading(false)
      if (logoInputRef.current !== null) {
        logoInputRef.current.value = ''
      }
    }
  }

  return (
    <div className='flex w-full min-w-0 flex-col gap-4'>
      <div className='flex flex-col gap-2'>
        <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Brand logo')}</p>
        <input
          ref={logoInputRef}
          type='file'
          accept='image/png,image/webp,image/jpeg'
          hidden
          onChange={(event) => void handleLogoFile(event.target.files?.[0] ?? null)}
        />
        <Button
          type='button'
          size='sm'
          variant='default'
          disabled={uploading}
          onClick={() => logoInputRef.current?.click()}
          className='w-full justify-center'
        >
          {uploading ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <UploadSimpleIcon aria-hidden='true' />}
          {uploading ? t('Uploading logo…') : t('Upload logo')}
        </Button>
        <p className='text-muted-foreground text-[11px] leading-4'>
          {t('PNG or WebP with transparent background works best (max 5 MB).')}
        </p>
        {uploadError !== null ? (
          <p role='alert' className='text-destructive text-xs'>
            {uploadError}
          </p>
        ) : null}
      </div>

      <div className='border-border flex flex-col gap-2 border-t pt-4'>
        <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Dynamic slots')}</p>
        <p className='text-muted-foreground text-[11px] leading-4'>
          {t('Bound automatically to each slide’s real copy in Create.')}
        </p>
        <div className='grid grid-cols-2 gap-1.5'>
          {SLOT_ITEMS.map(({ key, label }) => {
            const placed = activeSlots.has(key)

            return (
              <Button
                key={key}
                type='button'
                size='sm'
                variant='outline'
                onClick={() => onAddLayer(createSlotLayer(key))}
                className='h-8 min-w-0 justify-between overflow-hidden px-2.5 text-xs'
              >
                <span className='flex min-w-0 items-center gap-1.5 truncate'>
                  <TextboxIcon aria-hidden='true' className='size-3.5 shrink-0' />
                  <span className='truncate'>{tText(label)}</span>
                </span>
                {placed ? <span aria-hidden='true' className='bg-brand size-1.5 shrink-0 rounded-full' /> : null}
              </Button>
            )
          })}
        </div>
      </div>

      <div className='border-border flex flex-col gap-2 border-t pt-4'>
        <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Elements')}</p>
        <div className='grid grid-cols-2 gap-1.5'>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createTextLayer())}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <TextTIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Static text')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createShapeLayer('rectangle'))}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <SquareIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Card / Box')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createShapeLayer('circle'))}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <CircleIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Circle')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createShapeLayer('line'))}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <MinusIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Accent line')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createShapeLayer('stripes'))}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <LineSegmentsIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Stripes')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createShapeLayer('wave'))}
            className='h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <WaveSineIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Curved wave')}</span>
          </Button>
          <Button
            type='button'
            size='sm'
            variant='outline'
            onClick={() => onAddLayer(createScrimLayer('bottom'))}
            className='col-span-2 h-8 min-w-0 justify-start gap-1.5 overflow-hidden px-2.5 text-xs'
          >
            <GradientIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>{t('Gradient overlay')}</span>
          </Button>
        </div>
      </div>

      {!hasHtmlOverlay ? (
        <div className='border-border flex flex-col gap-2 border-t pt-4'>
          <Button
            type='button'
            size='sm'
            variant='ghost'
            onClick={() => setShowStarters((open) => !open)}
            className='h-8 w-full justify-between px-2 text-xs'
          >
            <span className='flex items-center gap-1.5 font-medium'>
              <LayoutIcon aria-hidden='true' className='size-3.5' />
              {t('Starter layouts')}
            </span>
            <span className='text-muted-foreground text-[11px]'>{showStarters ? t('Hide') : t('Choose')}</span>
          </Button>
          {showStarters ? (
            <div className='flex flex-col gap-1.5'>
              {MANUAL_TEMPLATE_STARTERS.map((starter) => (
                <button
                  key={starter.id}
                  type='button'
                  onClick={() => {
                    onApplyStarter(starter.layers())
                    setShowStarters(false)
                  }}
                  className='border-border hover:bg-accent/60 focus-visible:ring-ring flex flex-col gap-0.5 rounded-lg border p-2 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none'
                >
                  <span className='flex items-center gap-1.5 text-xs font-medium'>
                    <ImageIcon aria-hidden='true' className='text-muted-foreground size-3.5 shrink-0' />
                    {tText(starter.name)}
                  </span>
                  <span className='text-muted-foreground text-[11px] leading-4'>{tText(starter.description)}</span>
                </button>
              ))}
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  )
}

export default TemplateLayerPalette

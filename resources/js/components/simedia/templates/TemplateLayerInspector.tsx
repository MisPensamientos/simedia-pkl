import { useRef, useState } from 'react'

import {
  AlignBottomIcon,
  AlignCenterHorizontalIcon,
  AlignCenterVerticalIcon,
  AlignLeftIcon,
  AlignRightIcon,
  AlignTopIcon,
  CopySimpleIcon,
  SpinnerGapIcon,
  TextAlignCenterIcon,
  TextAlignJustifyIcon,
  TextAlignLeftIcon,
  TextAlignRightIcon,
  TrashIcon,
  UploadSimpleIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { uploadTemplateLogoAsset } from '@/components/simedia/templates/TemplateLayerPalette'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { alignLayerToCanvas, type LayerCanvasAlign } from '@/lib/template-layers'
import { TEMPLATE_FONTS, getTemplateFont } from '@/lib/template-fonts'
import type { SlotKey, TemplateLayer } from '@/types/template-config'
import type { WizardAspect } from '@/types/wizard'

const COLOR_SWATCHES = ['#FFFFFF', '#000000', '#10B981', '#FACC15', '#1D3A8A', '#0F172A', '#EF4444']
const FONT_WEIGHTS: Array<400 | 500 | 600 | 700 | 800> = [400, 500, 600, 700, 800]
const SLOT_OPTIONS: { key: SlotKey; label: string }[] = [
  { key: 'category', label: 'Category' },
  { key: 'headline', label: 'Headline' },
  { key: 'opening', label: 'Opening text' },
  { key: 'handle', label: 'Handle' },
  { key: 'source', label: 'Source' }
]
const HEX_COLOR = /^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/

const CHECKERBOARD_STYLE = {
  backgroundImage:
    'linear-gradient(45deg, rgba(128,128,128,0.28) 25%, transparent 25%), linear-gradient(-45deg, rgba(128,128,128,0.28) 25%, transparent 25%), linear-gradient(45deg, transparent 75%, rgba(128,128,128,0.28) 75%), linear-gradient(-45deg, transparent 75%, rgba(128,128,128,0.28) 75%)',
  backgroundSize: '10px 10px',
  backgroundPosition: '0 0, 0 5px, 5px -5px, -5px 0px'
}

const ColorRow = ({
  label,
  value,
  fallback,
  allowTransparent = false,
  onChange
}: {
  label: string
  value: string | null | undefined
  fallback: string
  allowTransparent?: boolean
  onChange: (next: string | null) => void
}) => {
  const { t } = useLocale()
  const isTransparent = value === 'transparent' || value === null || value === undefined || value === ''
  const pickerHex = !isTransparent && /^#[0-9a-f]{6}$/i.test(value) ? value : fallback

  return (
    <div className='flex flex-col gap-1.5'>
      <div className='flex items-center justify-between gap-2 text-xs'>
        <span className='min-w-0 truncate'>{label}</span>
        <span className='flex shrink-0 items-center gap-1.5'>
          <span
            className='border-border relative flex h-8 w-9 shrink-0 items-center justify-center overflow-hidden rounded-md border'
            style={isTransparent ? CHECKERBOARD_STYLE : { backgroundColor: pickerHex }}
          >
            {isTransparent ? (
              <span
                aria-hidden='true'
                className='bg-destructive/80 pointer-events-none h-px w-10 -rotate-45'
              />
            ) : null}
            <input
              type='color'
              aria-label={label}
              value={pickerHex}
              onChange={(event) => onChange(event.target.value)}
              className='absolute inset-0 size-full cursor-pointer opacity-0'
            />
          </span>
          <Input
            aria-label={`${label} hex`}
            className='h-8 w-30 font-mono text-xs'
            value={value ?? ''}
            placeholder={allowTransparent ? 'transparent' : fallback}
            onChange={(event) => {
              const raw = event.target.value.trim()
              if (raw === '') {
                onChange(allowTransparent ? 'transparent' : null)
                return
              }
              if (HEX_COLOR.test(raw)) {
                onChange(raw)
              }
            }}
          />
        </span>
      </div>
      <div className='flex flex-wrap items-center gap-1.5'>
        {COLOR_SWATCHES.map((swatch) => (
          <button
            key={swatch}
            type='button'
            aria-label={`Use ${swatch}`}
            className='border-border size-5 rounded-full border'
            style={{ backgroundColor: swatch }}
            onClick={() => onChange(swatch)}
          />
        ))}
        {allowTransparent ? (
          <Button
            type='button'
            size='xs'
            variant={isTransparent ? 'secondary' : 'outline'}
            onClick={() => onChange('transparent')}
          >
            {t('Transparent')}
          </Button>
        ) : null}
      </div>
    </div>
  )
}

export const TemplateLayerInspector = ({
  layer,
  aspect,
  onUpdate,
  onDuplicate,
  onDelete
}: {
  layer: TemplateLayer
  aspect: WizardAspect
  onUpdate: (patch: Partial<TemplateLayer>, coalesce?: boolean) => void
  onDuplicate: () => void
  onDelete: () => void
}) => {
  const { t, tText } = useLocale()
  const replaceInputRef = useRef<HTMLInputElement>(null)
  const [replacing, setReplacing] = useState(false)
  const [replaceError, setReplaceError] = useState<string | null>(null)

  const align = (direction: LayerCanvasAlign) => {
    onUpdate(alignLayerToCanvas(layer, direction, aspect))
  }

  const replaceLogo = async (file: File | null) => {
    if (file === null) return
    setReplacing(true)
    setReplaceError(null)

    try {
      const asset = await uploadTemplateLogoAsset(file)
      const ratio =
        asset.width && asset.height && asset.width > 0 ? asset.height / asset.width : null
      const nextHeight =
        ratio !== null && layer.lockAspectRatio !== false
          ? Math.round(Math.max(2, Math.min(180, layer.width * ratio)) * 10) / 10
          : layer.height

      onUpdate({
        src: asset.url,
        naturalWidth: asset.width,
        naturalHeight: asset.height,
        height: nextHeight
      })
    } catch (caught) {
      setReplaceError(caught instanceof Error ? caught.message : t('Logo upload failed.'))
    } finally {
      setReplacing(false)
      if (replaceInputRef.current !== null) replaceInputRef.current.value = ''
    }
  }

  const isTextLike = layer.type === 'slot' || layer.type === 'text'

  return (
    <div className='flex flex-col gap-4'>
      <div className='flex items-center justify-between gap-2'>
        <Input
          aria-label={t('Layer name')}
          value={layer.name}
          maxLength={60}
          onChange={(event) => onUpdate({ name: event.target.value }, true)}
          className='h-8 text-xs font-medium'
        />
        <div className='flex shrink-0 items-center gap-1'>
          <Button type='button' size='icon-sm' variant='outline' onClick={onDuplicate} aria-label={t('Duplicate layer')} title={t('Duplicate layer')}>
            <CopySimpleIcon aria-hidden='true' />
          </Button>
          <Button type='button' size='icon-sm' variant='outline' className='text-destructive' onClick={onDelete} aria-label={t('Delete layer')} title={t('Delete layer')}>
            <TrashIcon aria-hidden='true' />
          </Button>
        </div>
      </div>

      {layer.type === 'logo' ? (
        <div className='border-border flex flex-col gap-3 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Brand logo')}</p>
          {layer.src ? (
            <div
              className='border-border flex h-20 items-center justify-center rounded-lg border p-2'
              style={CHECKERBOARD_STYLE}
            >
              <img
                src={layer.src}
                alt={layer.name}
                className='max-h-full max-w-full object-contain'
                style={{
                  borderRadius: layer.borderRadius ? (layer.borderRadius >= 900 ? '999px' : `${Math.min(16, Math.round(layer.borderRadius / 4))}px`) : undefined
                }}
              />
            </div>
          ) : null}
          {layer.src && /\.jpe?g$/i.test(layer.src) ? (
            <p className='text-muted-foreground text-[11px] leading-4'>
              {t('JPEG files do not support transparency. Use Circle mask below or upload a PNG/WebP logo.')}
            </p>
          ) : null}
          <input
            ref={replaceInputRef}
            type='file'
            accept='image/png,image/webp,image/jpeg'
            hidden
            onChange={(event) => void replaceLogo(event.target.files?.[0] ?? null)}
          />
          <Button type='button' size='sm' variant='outline' disabled={replacing} onClick={() => replaceInputRef.current?.click()}>
            {replacing ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <UploadSimpleIcon aria-hidden='true' />}
            {replacing ? t('Uploading logo…') : t('Replace logo')}
          </Button>
          {replaceError !== null ? <p role='alert' className='text-destructive text-xs'>{replaceError}</p> : null}

          <div className='flex flex-col gap-1'>
            <span className='text-muted-foreground text-[11px]'>{t('Logo mask')}</span>
            <div className='grid grid-cols-3 gap-1 rounded-lg bg-muted p-1'>
              <Button
                type='button'
                size='xs'
                variant={(layer.borderRadius ?? 0) === 0 ? 'secondary' : 'ghost'}
                onClick={() => onUpdate({ borderRadius: 0, objectFit: 'contain' })}
              >
                {t('Original')}
              </Button>
              <Button
                type='button'
                size='xs'
                variant={(layer.borderRadius ?? 0) > 0 && (layer.borderRadius ?? 0) < 900 ? 'secondary' : 'ghost'}
                onClick={() => onUpdate({ borderRadius: 28, objectFit: 'cover' })}
              >
                {t('Rounded')}
              </Button>
              <Button
                type='button'
                size='xs'
                variant={(layer.borderRadius ?? 0) >= 900 ? 'secondary' : 'ghost'}
                onClick={() => onUpdate({ borderRadius: 999, objectFit: 'cover', height: layer.width })}
              >
                {t('Circle')}
              </Button>
            </div>
          </div>

          <div className='grid grid-cols-2 gap-1 rounded-lg bg-muted p-1'>
            <Button
              type='button'
              size='xs'
              variant={layer.objectFit !== 'cover' ? 'secondary' : 'ghost'}
              onClick={() => onUpdate({ objectFit: 'contain' })}
            >
              {t('Contain')}
            </Button>
            <Button
              type='button'
              size='xs'
              variant={layer.objectFit === 'cover' ? 'secondary' : 'ghost'}
              onClick={() => onUpdate({ objectFit: 'cover' })}
            >
              {t('Cover')}
            </Button>
          </div>

          <label className='flex items-center justify-between gap-2 text-xs'>
            <span>{t('Lock aspect ratio')}</span>
            <Switch
              checked={layer.lockAspectRatio !== false}
              onCheckedChange={(checked) => onUpdate({ lockAspectRatio: checked })}
            />
          </label>
        </div>
      ) : null}

      {layer.type === 'slot' ? (
        <div className='border-border flex flex-col gap-2.5 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Dynamic slot')}</p>
          <div className='grid grid-cols-2 gap-1'>
            {SLOT_OPTIONS.map(({ key, label }) => (
              <Button
                key={key}
                type='button'
                size='xs'
                variant={layer.slotKey === key ? 'secondary' : 'outline'}
                onClick={() => onUpdate({ slotKey: key, name: label })}
              >
                {tText(label)}
              </Button>
            ))}
          </div>
          <label className='flex items-center justify-between gap-2 text-xs'>
            <span>{t('Hide when empty')}</span>
            <Switch
              checked={layer.hideIfEmpty !== false}
              onCheckedChange={(checked) => onUpdate({ hideIfEmpty: checked })}
            />
          </label>
        </div>
      ) : null}

      {layer.type === 'text' ? (
        <div className='border-border flex flex-col gap-2 border-t pt-3'>
          <Label htmlFor='layer-static-text' className='text-xs'>{t('Text content')}</Label>
          <Textarea
            id='layer-static-text'
            rows={2}
            maxLength={500}
            value={layer.text ?? ''}
            onChange={(event) => onUpdate({ text: event.target.value }, true)}
            className='text-xs'
          />
        </div>
      ) : null}

      {layer.type === 'scrim' ? (
        <div className='border-border flex flex-col gap-3 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Gradient overlay')}</p>
          <div className='grid grid-cols-3 gap-1 rounded-lg bg-muted p-1'>
            {(['bottom', 'top', 'full'] as const).map((dir) => (
              <Button
                key={dir}
                type='button'
                size='xs'
                variant={(layer.scrimDirection ?? 'bottom') === dir ? 'secondary' : 'ghost'}
                onClick={() => onUpdate({ scrimDirection: dir })}
                className='capitalize'
              >
                {tText(dir === 'bottom' ? 'Bottom' : dir === 'top' ? 'Top' : 'Full')}
              </Button>
            ))}
          </div>
          <ColorRow
            label={t('Scrim color')}
            value={layer.scrimColor ?? '#000000'}
            fallback='#000000'
            onChange={(next) => onUpdate({ scrimColor: next ?? '#000000' }, true)}
          />
          {(layer.scrimDirection ?? 'bottom') !== 'full' ? (
            <label className='flex flex-col gap-1 text-xs'>
              <span className='flex items-center justify-between'>
                <span>{t('Coverage')}</span>
                <span className='font-mono tabular-nums'>{layer.scrimCoverage ?? 78}%</span>
              </span>
              <input
                type='range'
                min={20}
                max={100}
                value={layer.scrimCoverage ?? 78}
                onChange={(event) => onUpdate({ scrimCoverage: Number(event.target.value) }, true)}
                className='accent-primary w-full'
              />
            </label>
          ) : null}
          <label className='flex flex-col gap-1 text-xs'>
            <span className='flex items-center justify-between'>
              <span>{t('Opacity')}</span>
              <span className='font-mono tabular-nums'>{layer.opacity ?? 90}%</span>
            </span>
            <input
              type='range'
              min={0}
              max={100}
              value={layer.opacity ?? 90}
              onChange={(event) => onUpdate({ opacity: Number(event.target.value) }, true)}
              className='accent-primary w-full'
            />
          </label>
        </div>
      ) : (
        <div className='border-border flex flex-col gap-3 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Position & size')}</p>

          <div className='grid grid-cols-6 gap-1'>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('left')} aria-label={t('Align left')} title={t('Align left')}>
              <AlignLeftIcon aria-hidden='true' className='size-3.5' />
            </Button>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('center-x')} aria-label={t('Align center horizontally')} title={t('Align center horizontally')}>
              <AlignCenterHorizontalIcon aria-hidden='true' className='size-3.5' />
            </Button>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('right')} aria-label={t('Align right')} title={t('Align right')}>
              <AlignRightIcon aria-hidden='true' className='size-3.5' />
            </Button>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('top')} aria-label={t('Align top')} title={t('Align top')}>
              <AlignTopIcon aria-hidden='true' className='size-3.5' />
            </Button>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('center-y')} aria-label={t('Align center vertically')} title={t('Align center vertically')}>
              <AlignCenterVerticalIcon aria-hidden='true' className='size-3.5' />
            </Button>
            <Button type='button' size='icon-xs' variant='outline' onClick={() => align('bottom')} aria-label={t('Align bottom')} title={t('Align bottom')}>
              <AlignBottomIcon aria-hidden='true' className='size-3.5' />
            </Button>
          </div>

          <div className='grid grid-cols-2 gap-2'>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>X (cqw)</span>
              <Input
                type='number'
                step={0.5}
                value={layer.x}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ x: Math.max(-50, Math.min(150, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>Y (cqw)</span>
              <Input
                type='number'
                step={0.5}
                value={layer.y}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ y: Math.max(-50, Math.min(220, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Width')} (cqw)</span>
              <Input
                type='number'
                step={0.5}
                min={0.3}
                max={120}
                value={layer.width}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (!Number.isFinite(val)) return
                  const width = Math.max(0.3, Math.min(120, val))
                  if (layer.type === 'logo' && layer.lockAspectRatio !== false && layer.naturalWidth && layer.naturalHeight) {
                    const height = Math.round(Math.max(2, Math.min(180, width * (layer.naturalHeight / layer.naturalWidth))) * 10) / 10
                    onUpdate({ width, height }, true)
                  } else {
                    onUpdate({ width }, true)
                  }
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Height')} (cqw)</span>
              <Input
                type='number'
                step={0.5}
                min={0.3}
                max={220}
                placeholder='auto'
                value={layer.height ?? ''}
                onChange={(event) => {
                  if (event.target.value.trim() === '') {
                    onUpdate({ height: null }, true)
                    return
                  }
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ height: Math.max(0.3, Math.min(220, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
          </div>

          <div className='grid grid-cols-2 gap-2'>
            <label className='flex flex-col gap-1 text-xs'>
              <span className='flex items-center justify-between text-[11px]'>
                <span className='text-muted-foreground'>{t('Opacity')}</span>
                <span className='font-mono tabular-nums'>{layer.opacity ?? 100}%</span>
              </span>
              <input
                type='range'
                min={0}
                max={100}
                value={layer.opacity ?? 100}
                onChange={(event) => onUpdate({ opacity: Number(event.target.value) }, true)}
                className='accent-primary w-full'
              />
            </label>
            <label className='flex flex-col gap-1 text-xs'>
              <span className='flex items-center justify-between text-[11px]'>
                <span className='text-muted-foreground'>{t('Rotation')}</span>
                <span className='font-mono tabular-nums'>{layer.rotation ?? 0}°</span>
              </span>
              <input
                type='range'
                min={-180}
                max={180}
                value={layer.rotation ?? 0}
                onChange={(event) => onUpdate({ rotation: Number(event.target.value) }, true)}
                className='accent-primary w-full'
              />
            </label>
          </div>
        </div>
      )}

      {isTextLike ? (
        <div className='border-border flex flex-col gap-3 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Typography')}</p>

          <div className='flex flex-col gap-1 text-xs'>
            <span className='text-muted-foreground text-[11px]'>{t('Font family')}</span>
            <Select
              value={layer.fontFamily ?? 'inherit'}
              onValueChange={(value) => onUpdate({ fontFamily: !value || value === 'inherit' ? null : value })}
            >
              <SelectTrigger size='sm' className='w-full text-xs' aria-label={t('Font family')}>
                <SelectValue>
                  {(() => {
                    const selectedFont = getTemplateFont(layer.fontFamily)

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
                value={layer.fontSize ?? 32}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val) && val > 0) onUpdate({ fontSize: Math.max(1, Math.min(500, val)) }, true)
                }}
                className='h-8 w-20 font-mono text-xs tabular-nums'
              />
            </span>
            <input
              type='range'
              min={8}
              max={120}
              value={Math.max(8, Math.min(120, layer.fontSize ?? 32))}
              onChange={(event) => onUpdate({ fontSize: Number(event.target.value) }, true)}
              className='accent-primary w-full'
            />
          </label>

          <div className='flex items-center justify-between gap-2'>
            <span className='text-xs'>{t('Weight')}</span>
            <div className='flex gap-1'>
              {FONT_WEIGHTS.map((weight) => (
                <Button
                  key={weight}
                  type='button'
                  size='xs'
                  variant={(layer.fontWeight ?? 700) === weight ? 'secondary' : 'outline'}
                  onClick={() => onUpdate({ fontWeight: weight })}
                  className='h-7 px-1.5 font-mono text-[11px]'
                >
                  {weight}
                </Button>
              ))}
            </div>
          </div>

          <div className='flex items-center justify-between gap-2'>
            <span className='text-xs'>{t('Alignment')}</span>
            <div className='flex gap-1'>
              {(
                [
                  ['left', TextAlignLeftIcon, 'Align text left'],
                  ['center', TextAlignCenterIcon, 'Align text center'],
                  ['right', TextAlignRightIcon, 'Align text right'],
                  ['justify', TextAlignJustifyIcon, 'Justify text']
                ] as const
              ).map(([alignKey, Icon, aria]) => (
                <Button
                  key={alignKey}
                  type='button'
                  size='icon-xs'
                  variant={(layer.textAlign ?? 'left') === alignKey ? 'secondary' : 'outline'}
                  onClick={() => onUpdate({ textAlign: alignKey })}
                  aria-label={tText(aria)}
                >
                  <Icon aria-hidden='true' className='size-3.5' />
                </Button>
              ))}
            </div>
          </div>

          <div className='grid grid-cols-2 gap-2'>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Line height')}</span>
              <Input
                type='number'
                step={0.05}
                min={0.8}
                max={2.4}
                value={layer.lineHeight ?? 1.2}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ lineHeight: Math.max(0.8, Math.min(2.4, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Letter spacing')}</span>
              <Input
                type='number'
                step={0.01}
                min={-0.1}
                max={0.4}
                value={layer.letterSpacing ?? 0}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ letterSpacing: Math.max(-0.1, Math.min(0.4, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
          </div>

          <label className='flex items-center justify-between gap-2 text-xs'>
            <span>{t('Uppercase')}</span>
            <Switch checked={Boolean(layer.uppercase)} onCheckedChange={(checked) => onUpdate({ uppercase: checked })} />
          </label>

          <ColorRow
            label={t('Text color')}
            value={layer.color ?? '#FFFFFF'}
            fallback='#FFFFFF'
            onChange={(next) => onUpdate({ color: next ?? '#FFFFFF' }, true)}
          />
        </div>
      ) : null}

      {layer.type === 'shape' ? (
        <div className='border-border flex flex-col gap-2.5 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Shape')}</p>
          <div className='grid grid-cols-3 gap-1 rounded-lg bg-muted p-1'>
            {(['rectangle', 'circle', 'line', 'stripes', 'wave'] as const).map((kind) => (
              <Button
                key={kind}
                type='button'
                size='xs'
                variant={(layer.shapeKind ?? 'rectangle') === kind ? 'secondary' : 'ghost'}
                onClick={() =>
                  onUpdate({
                    shapeKind: kind,
                    ...(kind === 'line'
                      ? { height: 0.5 }
                      : kind === 'circle'
                        ? { height: layer.width }
                        : kind === 'wave'
                          ? { width: 100, height: 9 }
                          : {})
                  })
                }
                className='capitalize'
              >
                {tText(kind === 'rectangle' ? 'Box' : kind === 'circle' ? 'Circle' : kind === 'line' ? 'Line' : kind === 'stripes' ? 'Stripes' : 'Wave')}
              </Button>
            ))}
          </div>
        </div>
      ) : null}

      {layer.type !== 'scrim' ? (
        <div className='border-border flex flex-col gap-3 border-t pt-3'>
          <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>
            {layer.type === 'logo' ? t('Backdrop & border') : t('Fill & border')}
          </p>

          <ColorRow
            label={t('Background')}
            value={layer.background ?? 'transparent'}
            fallback='#000000'
            allowTransparent
            onChange={(next) => onUpdate({ background: next ?? 'transparent' }, true)}
          />

          <div className='grid grid-cols-2 gap-2'>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Radius')} (px)</span>
              <Input
                type='number'
                min={0}
                max={999}
                value={layer.borderRadius ?? 0}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ borderRadius: Math.max(0, Math.min(999, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
            <label className='flex flex-col gap-1 text-[11px]'>
              <span className='text-muted-foreground'>{t('Border width')}</span>
              <Input
                type='number'
                min={0}
                max={24}
                value={layer.borderWidth ?? 0}
                onChange={(event) => {
                  const val = Number(event.target.value)
                  if (Number.isFinite(val)) onUpdate({ borderWidth: Math.max(0, Math.min(24, val)) }, true)
                }}
                className='h-8 font-mono text-xs tabular-nums'
              />
            </label>
          </div>

          {(layer.borderWidth ?? 0) > 0 ? (
            <ColorRow
              label={t('Border color')}
              value={layer.borderColor ?? '#FFFFFF'}
              fallback='#FFFFFF'
              allowTransparent
              onChange={(next) => onUpdate({ borderColor: next ?? 'transparent' }, true)}
            />
          ) : null}

          {layer.type !== 'shape' ? (
            <div className='grid grid-cols-2 gap-2'>
              <label className='flex flex-col gap-1 text-[11px]'>
                <span className='text-muted-foreground'>{t('Padding X')} (cqw)</span>
                <Input
                  type='number'
                  step={0.5}
                  min={0}
                  max={20}
                  value={layer.paddingX ?? 0}
                  onChange={(event) => {
                    const val = Number(event.target.value)
                    if (Number.isFinite(val)) onUpdate({ paddingX: Math.max(0, Math.min(20, val)) }, true)
                  }}
                  className='h-8 font-mono text-xs tabular-nums'
                />
              </label>
              <label className='flex flex-col gap-1 text-[11px]'>
                <span className='text-muted-foreground'>{t('Padding Y')} (cqw)</span>
                <Input
                  type='number'
                  step={0.5}
                  min={0}
                  max={20}
                  value={layer.paddingY ?? 0}
                  onChange={(event) => {
                    const val = Number(event.target.value)
                    if (Number.isFinite(val)) onUpdate({ paddingY: Math.max(0, Math.min(20, val)) }, true)
                  }}
                  className='h-8 font-mono text-xs tabular-nums'
                />
              </label>
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  )
}

export default TemplateLayerInspector

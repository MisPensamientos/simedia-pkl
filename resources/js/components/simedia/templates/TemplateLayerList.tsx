import {
  ArrowDownIcon,
  ArrowUpIcon,
  CircleIcon,
  CopySimpleIcon,
  EyeIcon,
  EyeSlashIcon,
  GradientIcon,
  ImageIcon,
  LineSegmentsIcon,
  LockSimpleIcon,
  LockSimpleOpenIcon,
  MinusIcon,
  SquareIcon,
  TextboxIcon,
  TextTIcon,
  TrashIcon,
  WaveSineIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import type { TemplateLayer } from '@/types/template-config'

const layerIcon = (layer: TemplateLayer) => {
  switch (layer.type) {
    case 'logo':
      return <ImageIcon aria-hidden='true' className='size-3.5 shrink-0' />
    case 'slot':
      return <TextboxIcon aria-hidden='true' className='size-3.5 shrink-0' />
    case 'text':
      return <TextTIcon aria-hidden='true' className='size-3.5 shrink-0' />
    case 'scrim':
      return <GradientIcon aria-hidden='true' className='size-3.5 shrink-0' />
    case 'shape':
      if (layer.shapeKind === 'circle') return <CircleIcon aria-hidden='true' className='size-3.5 shrink-0' />
      if (layer.shapeKind === 'line') return <MinusIcon aria-hidden='true' className='size-3.5 shrink-0' />
      if (layer.shapeKind === 'stripes') return <LineSegmentsIcon aria-hidden='true' className='size-3.5 shrink-0' />
      if (layer.shapeKind === 'wave') return <WaveSineIcon aria-hidden='true' className='size-3.5 shrink-0' />
      return <SquareIcon aria-hidden='true' className='size-3.5 shrink-0' />
  }
}

export const TemplateLayerList = ({
  layers,
  selectedLayerIds,
  onSelect,
  onMove,
  onToggleVisible,
  onToggleLocked,
  onDuplicate,
  onDelete
}: {
  layers: TemplateLayer[]
  selectedLayerIds: string[]
  onSelect: (id: string, shiftKey: boolean) => void
  onMove: (id: string, direction: 'up' | 'down') => void
  onToggleVisible: (id: string) => void
  onToggleLocked: (id: string) => void
  onDuplicate: (id: string) => void
  onDelete: (id: string) => void
}) => {
  const { t } = useLocale()
  // Display top-most z-index layer first (Figma / Canva convention)
  const ordered = [...layers].reverse()

  return (
    <div className='border-border flex flex-col gap-2 border-t pt-4'>
      <div className='flex items-center justify-between gap-2'>
        <p className='text-xs font-semibold tracking-wide uppercase text-muted-foreground'>{t('Layers')}</p>
        <span className='text-muted-foreground font-mono text-[11px] tabular-nums'>{layers.length}</span>
      </div>

      {ordered.length === 0 ? (
        <p className='border-border text-muted-foreground rounded-lg border border-dashed p-3 text-xs leading-5'>
          {t('No layers yet. Upload a logo or add dynamic slots and elements above.')}
        </p>
      ) : (
        <ul className='flex flex-col gap-1' aria-label={t('Template layers')}>
          {ordered.map((layer, visualIndex) => {
            const isSelected = selectedLayerIds.includes(layer.id)
            const canMoveUp = visualIndex > 0
            const canMoveDown = visualIndex < ordered.length - 1

            return (
              <li
                key={layer.id}
                className={cn(
                  'group flex items-center gap-1 rounded-lg border px-2 py-1.5 transition-colors',
                  isSelected
                    ? 'border-primary/50 bg-accent text-foreground'
                    : 'border-transparent hover:bg-muted/60',
                  !layer.visible && 'opacity-55'
                )}
              >
                <button
                  type='button'
                  onClick={(event) => onSelect(layer.id, event.shiftKey)}
                  className='flex min-w-0 flex-1 items-center gap-2 text-left text-xs focus-visible:outline-none'
                >
                  <span className='text-muted-foreground'>{layerIcon(layer)}</span>
                  <span className='min-w-0 flex-1 truncate font-medium'>{layer.name}</span>
                  {layer.type === 'slot' && layer.slotKey ? (
                    <span className='bg-muted text-muted-foreground shrink-0 rounded px-1 py-0.5 font-mono text-[10px]'>
                      {layer.slotKey}
                    </span>
                  ) : null}
                </button>

                <div className='flex shrink-0 items-center gap-0.5'>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    disabled={!canMoveUp}
                    onClick={() => onMove(layer.id, 'up')}
                    aria-label={t('Bring forward')}
                    title={t('Bring forward')}
                  >
                    <ArrowUpIcon aria-hidden='true' className='size-3' />
                  </Button>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    disabled={!canMoveDown}
                    onClick={() => onMove(layer.id, 'down')}
                    aria-label={t('Send backward')}
                    title={t('Send backward')}
                  >
                    <ArrowDownIcon aria-hidden='true' className='size-3' />
                  </Button>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    onClick={() => onToggleVisible(layer.id)}
                    aria-label={layer.visible ? t('Hide layer') : t('Show layer')}
                    title={layer.visible ? t('Hide layer') : t('Show layer')}
                  >
                    {layer.visible ? <EyeIcon aria-hidden='true' className='size-3' /> : <EyeSlashIcon aria-hidden='true' className='size-3' />}
                  </Button>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    onClick={() => onToggleLocked(layer.id)}
                    aria-label={layer.locked ? t('Unlock layer') : t('Lock layer')}
                    title={layer.locked ? t('Unlock layer') : t('Lock layer')}
                  >
                    {layer.locked ? <LockSimpleIcon aria-hidden='true' className='size-3' /> : <LockSimpleOpenIcon aria-hidden='true' className='size-3' />}
                  </Button>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    onClick={() => onDuplicate(layer.id)}
                    aria-label={t('Duplicate layer')}
                    title={t('Duplicate layer')}
                  >
                    <CopySimpleIcon aria-hidden='true' className='size-3' />
                  </Button>
                  <Button
                    type='button'
                    size='icon-xs'
                    variant='ghost'
                    className='text-destructive hover:text-destructive'
                    onClick={() => onDelete(layer.id)}
                    aria-label={t('Delete layer')}
                    title={t('Delete layer')}
                  >
                    <TrashIcon aria-hidden='true' className='size-3' />
                  </Button>
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}

export default TemplateLayerList

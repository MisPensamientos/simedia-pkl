import type { PointerEvent, RefObject } from 'react'

import type { ActiveSnapGuides, ResizeHandleSpec } from '@/lib/template-snap'

export type TargetBoxRect = {
  left: number
  top: number
  width: number
  height: number
}

type TemplateSlideEditorOverlayProps = {
  activeGuides: ActiveSnapGuides
  showResizeEditor: boolean
  editorRef: RefObject<HTMLDivElement | null>
  targetRect: TargetBoxRect | null
  resizeHandles: readonly ResizeHandleSpec[]
  onStartResize: (handle: string, event: PointerEvent<HTMLDivElement>) => void
  onMoveResize: (event: PointerEvent<HTMLDivElement>) => void
  onFinishResize: (event: PointerEvent<HTMLDivElement>) => void
}

export const TemplateSlideEditorOverlay = ({
  activeGuides,
  showResizeEditor,
  editorRef,
  targetRect,
  resizeHandles,
  onStartResize,
  onMoveResize,
  onFinishResize
}: TemplateSlideEditorOverlayProps) => (
  <>
    {activeGuides.vertical !== null || activeGuides.horizontal !== null ? (
      <div aria-hidden='true' className='pointer-events-none absolute inset-0 z-20'>
        {activeGuides.vertical !== null ? (
          <div
            className='pointer-events-none absolute w-0 border-l border-dashed border-pink-500'
            style={{
              left: activeGuides.vertical.linePos,
              top: activeGuides.vertical.spanStart,
              height: activeGuides.vertical.spanLength
            }}
          />
        ) : null}
        {activeGuides.horizontal !== null ? (
          <div
            className='pointer-events-none absolute h-0 border-t border-dashed border-pink-500'
            style={{
              top: activeGuides.horizontal.linePos,
              left: activeGuides.horizontal.spanStart,
              width: activeGuides.horizontal.spanLength
            }}
          />
        ) : null}
      </div>
    ) : null}
    {showResizeEditor ? (
      <div ref={editorRef} className='pointer-events-none absolute inset-0 z-20'>
        {targetRect !== null ? (
          <>
            <div
              className='pointer-events-none absolute border-2 border-blue-500'
              style={{ left: targetRect.left, top: targetRect.top, width: targetRect.width, height: targetRect.height }}
            />
            {resizeHandles.map(([handle, x, y, cursor]) => (
              <div
                key={handle}
                role='button'
                aria-label={`Resize ${handle}`}
                className='pointer-events-auto absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-sm border-2 border-blue-500 bg-white'
                style={{ left: targetRect.left + (targetRect.width * x) / 100, top: targetRect.top + (targetRect.height * y) / 100, cursor }}
                onPointerDown={(event) => onStartResize(handle, event)}
                onPointerMove={onMoveResize}
                onPointerUp={onFinishResize}
                onPointerCancel={onFinishResize}
              />
            ))}
          </>
        ) : null}
      </div>
    ) : null}
  </>
)

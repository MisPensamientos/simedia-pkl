import { useCallback, useEffect, useRef, useState } from 'react'
import type { MouseEvent, PointerEvent, TouchEvent } from 'react'

/** A swipe or drag shorter than this is a drift or click, not a slide change. */
const SWIPE_DISTANCE = 40

/** Dragging beyond this suppresses the trailing click so CardFlip never turns after a drag. */
const DRAG_CLICK_THRESHOLD = 6

/**
 * A trackpad streams its events about every 16ms. A pause this long ends the flick.
 *
 * This is what makes a second flick work immediately: the decision is taken from the stream itself,
 * not from a timer that would have to expire first.
 */
const STREAM_GAP_MS = 35

/**
 * A push this strong out of a decayed tail or a re-acceleration spike starts a new flick mid-inertia.
 */
const PUSH_MIN = 24

/** Magnitude at or below this is the tail end of a flick's inertia, not a fresh push. */
const TAIL_MAX = 12

/** Ignore pointer drags that start on interactive controls inside the canvas. */
const INTERACTIVE_SELECTOR = 'button, a, input, select, textarea, [contenteditable="true"], [data-no-swipe]'

/**
 * Moves a carousel on mouse drag, horizontal trackpad/Shift+wheel flick, touch swipe, or Arrow keys.
 *
 * One flick is one slide: the inertia that follows it is the same flick, so it must not walk the
 * carousel to the end. Reversing direction or accelerating mid-inertia fires immediately with zero
 * dead pause.
 */
export const useSlideSwipe = ({
  count,
  index,
  onChange,
  mouseDrag = true,
  keyboard = false
}: {
  count: number
  index: number
  onChange: (index: number) => void
  /** Allow desktop mouse click-and-drag on the canvas; disable on editable template canvases. */
  mouseDrag?: boolean
  /** Listen for ArrowLeft / ArrowRight when no form field is focused. */
  keyboard?: boolean
}) => {
  // The listener outlives the render that created it, so it reads the live slide state from here
  // instead of from a closure captured when it was attached.
  const latest = useRef({ count, index, onChange })
  latest.current = { count, index, onChange }

  const lastAt = useRef(0)
  const lastMagnitude = useRef(0)
  const lastDirection = useRef(0)
  const start = useRef<{ x: number; y: number } | null>(null)
  const pointerDrag = useRef<{ pointerId: number; startX: number; startY: number; moved: boolean } | null>(null)
  const suppressClick = useRef(false)
  const detach = useRef<(() => void) | null>(null)

  const [dragOffset, setDragOffset] = useState(0)
  const [dragging, setDragging] = useState(false)

  const viewportRef = useCallback((element: HTMLDivElement | null) => {
    detach.current?.()
    detach.current = null

    if (!element) {
      return
    }

    const onWheel = (event: WheelEvent): void => {
      const { count: total, index: current, onChange: change } = latest.current
      const horizontal = event.deltaX !== 0 ? event.deltaX : event.shiftKey ? event.deltaY : 0

      if (horizontal === 0 || (event.deltaX !== 0 && Math.abs(event.deltaX) <= Math.abs(event.deltaY))) {
        return
      }

      event.preventDefault()

      if (total < 2) {
        return
      }

      const now = Date.now()
      const magnitude = Math.abs(horizontal)
      const direction = horizontal > 0 ? 1 : -1
      const reversed = lastDirection.current !== 0 && direction !== lastDirection.current
      const reaccelerated = lastMagnitude.current > 0 && magnitude > lastMagnitude.current * 1.5 && magnitude >= PUSH_MIN
      const isNewFlick =
        reversed ||
        now - lastAt.current > STREAM_GAP_MS ||
        reaccelerated ||
        (lastMagnitude.current <= TAIL_MAX && magnitude >= PUSH_MIN)

      lastAt.current = now
      lastMagnitude.current = magnitude
      lastDirection.current = direction

      // Every later event of this flick belongs to the slide it already moved.
      if (isNewFlick) {
        change(Math.min(total - 1, Math.max(0, current + direction)))
      }
    }

    element.addEventListener('wheel', onWheel, { passive: false })

    detach.current = () => element.removeEventListener('wheel', onWheel)
  }, [])

  useEffect(() => {
    if (!keyboard || count < 2) {
      return
    }

    const onKeyDown = (event: KeyboardEvent): void => {
      if (event.target instanceof HTMLElement && event.target.closest('input, textarea, select, [contenteditable="true"]')) {
        return
      }

      if (event.metaKey || event.ctrlKey || event.altKey) {
        return
      }

      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
        return
      }

      event.preventDefault()
      const { count: total, index: current, onChange: change } = latest.current
      change(event.key === 'ArrowLeft' ? Math.max(0, current - 1) : Math.min(total - 1, current + 1))
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [keyboard, count])

  const onPointerDown = (event: PointerEvent<HTMLElement>): void => {
    if (!mouseDrag || count < 2 || event.pointerType !== 'mouse' || event.button !== 0) {
      return
    }

    if (event.target instanceof Element && event.target.closest(INTERACTIVE_SELECTOR)) {
      return
    }

    pointerDrag.current = {
      pointerId: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      moved: false
    }
    suppressClick.current = false
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const onPointerMove = (event: PointerEvent<HTMLElement>): void => {
    const active = pointerDrag.current

    if (!active || active.pointerId !== event.pointerId) {
      return
    }

    const dx = event.clientX - active.startX
    const dy = event.clientY - active.startY

    if (!active.moved && Math.abs(dx) > DRAG_CLICK_THRESHOLD && Math.abs(dx) > Math.abs(dy)) {
      active.moved = true
      setDragging(true)
    }

    if (!active.moved) {
      return
    }

    const atLeadingEdge = index === 0 && dx > 0
    const atTrailingEdge = index >= count - 1 && dx < 0
    setDragOffset(atLeadingEdge || atTrailingEdge ? dx * 0.3 : dx)
  }

  const finishPointerDrag = (event: PointerEvent<HTMLElement>, commit: boolean): void => {
    const active = pointerDrag.current

    if (!active || active.pointerId !== event.pointerId) {
      return
    }

    pointerDrag.current = null

    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId)
    }

    const dx = event.clientX - active.startX
    const dy = event.clientY - active.startY

    if (active.moved) {
      suppressClick.current = true
    }

    setDragging(false)
    setDragOffset(0)

    if (commit && count >= 2 && Math.abs(dx) >= SWIPE_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
      onChange(Math.min(count - 1, Math.max(0, index + (dx < 0 ? 1 : -1))))
    }
  }

  const onPointerUp = (event: PointerEvent<HTMLElement>): void => {
    finishPointerDrag(event, true)
  }

  const onPointerCancel = (event: PointerEvent<HTMLElement>): void => {
    finishPointerDrag(event, false)
  }

  const onClickCapture = (event: MouseEvent<HTMLElement>): void => {
    if (!suppressClick.current) {
      return
    }

    suppressClick.current = false
    event.preventDefault()
    event.stopPropagation()
  }

  const onTouchStart = (event: TouchEvent<HTMLElement>): void => {
    const touch = event.touches[0]
    start.current = touch ? { x: touch.clientX, y: touch.clientY } : null
  }

  const onTouchEnd = (event: TouchEvent<HTMLElement>): void => {
    const origin = start.current
    const touch = event.changedTouches[0]
    start.current = null

    if (!origin || !touch || count < 2) {
      return
    }

    const dx = touch.clientX - origin.x
    const dy = touch.clientY - origin.y

    if (Math.abs(dx) > SWIPE_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
      onChange(Math.min(count - 1, Math.max(0, index + (dx < 0 ? 1 : -1))))
    }
  }

  const cursorClass =
    mouseDrag && count > 1
      ? dragging
        ? 'cursor-grabbing select-none'
        : 'cursor-grab select-none'
      : ''

  return {
    viewportRef,
    onTouchStart,
    onTouchEnd,
    onPointerDown,
    onPointerMove,
    onPointerUp,
    onPointerCancel,
    onClickCapture,
    dragOffset,
    dragging,
    cursorClass
  }
}

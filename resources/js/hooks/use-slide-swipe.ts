import { useCallback, useRef } from 'react'
import type { TouchEvent } from 'react'

/** A swipe shorter than this is a scroll that drifted sideways, not a slide change. */
const SWIPE_DISTANCE = 40

/**
 * How long the wheel must go quiet before a new flick starts a new sweep.
 *
 * A trackpad flick keeps emitting inertial events after the fingers stop. Those events belong to
 * the flick that has already started sweeping; only a real gap begins another one.
 */
const WHEEL_GESTURE_GAP_MS = 170

/**
 * The pause between two steps of one sweep.
 *
 * Longer than the 300ms slide transition in `SlideTrack`, so each slide lands and rests before the
 * next one leaves. A shorter pause would stack the transitions and read as one blurred jump.
 */
const STEP_PAUSE_MS = 380

/**
 * A flick moves one step at a time until the end of the carousel, pausing on each slide.
 *
 * One flick used to move exactly one slide, which left the reader flicking repeatedly to reach the
 * end. A sweep covers the rest of the row, but slowly: every step waits out the transition, so the
 * journey is legible instead of a jump cut. Any pointer press stops the sweep where it is, so the
 * reader is never carried past the slide they stopped to look at.
 */
const sweep = ({
  total,
  from,
  direction,
  change,
  timer
}: {
  total: number
  from: number
  direction: -1 | 1
  change: (index: number) => void
  timer: { current: ReturnType<typeof setTimeout> | null }
}): void => {
  const next = from + direction

  if (next < 0 || next > total - 1) {
    return
  }

  change(next)

  if (next === 0 || next === total - 1) {
    return
  }

  timer.current = setTimeout(
    () => sweep({ total, from: next, direction, change, timer }),
    STEP_PAUSE_MS
  )
}

/**
 * Moves a carousel on a horizontal trackpad flick or a touch swipe.
 *
 * The wheel listener is attached natively rather than through `onWheel`: React registers wheel
 * handlers as passive, so `preventDefault` there is ignored and the page scrolls sideways behind
 * the canvas. A horizontal gesture over the canvas belongs to the carousel and must not move the
 * page; a vertical gesture still scrolls whatever the canvas sits in.
 *
 * It goes on through a callback ref, not an effect: the dialog and the wizard mount their canvas
 * after the first render, and an effect keyed on the slide index only re-ran once the reader had
 * already pressed an arrow. A callback ref attaches the moment the node exists and detaches when it
 * leaves, so the first gesture after opening works.
 */
export const useSlideSwipe = ({
  count,
  index,
  onChange
}: {
  count: number
  index: number
  onChange: (index: number) => void
}) => {
  // The listener outlives the render that created it, so it reads the live slide state from here
  // instead of from a closure captured when it was attached.
  const latest = useRef({ count, index, onChange })
  latest.current = { count, index, onChange }

  const lastWheel = useRef(0)
  const start = useRef<{ x: number; y: number } | null>(null)
  const detach = useRef<(() => void) | null>(null)
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)

  const stop = useCallback(() => {
    if (timer.current !== null) {
      clearTimeout(timer.current)
      timer.current = null
    }
  }, [])

  const viewportRef = useCallback(
    (element: HTMLDivElement | null) => {
      detach.current?.()
      detach.current = null

      if (!element) {
        return
      }

      const onWheel = (event: WheelEvent): void => {
        const { count: total, index: current, onChange: change } = latest.current

        if (Math.abs(event.deltaX) <= Math.abs(event.deltaY)) {
          return
        }

        event.preventDefault()

        if (total < 2) {
          return
        }

        const now = Date.now()
        const isNewGesture = now - lastWheel.current > WHEEL_GESTURE_GAP_MS
        lastWheel.current = now

        // The rest of this flick belongs to the sweep it already started.
        if (!isNewGesture) {
          return
        }

        stop()
        sweep({ total, from: current, direction: event.deltaX > 0 ? 1 : -1, change, timer })
      }

      // A click, tap, or keypress means the reader wants to stay on this slide.
      element.addEventListener('wheel', onWheel, { passive: false })
      element.addEventListener('pointerdown', stop)

      detach.current = () => {
        element.removeEventListener('wheel', onWheel)
        element.removeEventListener('pointerdown', stop)
        stop()
      }
    },
    [stop]
  )

  const onTouchStart = (event: TouchEvent<HTMLElement>): void => {
    stop()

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
      sweep({ total: count, from: index, direction: dx < 0 ? 1 : -1, change: onChange, timer })
    }
  }

  return { viewportRef, onTouchStart, onTouchEnd }
}

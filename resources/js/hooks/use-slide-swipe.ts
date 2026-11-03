import { useCallback, useRef } from 'react'
import type { TouchEvent } from 'react'

/** A swipe shorter than this is a scroll that drifted sideways, not a slide change. */
const SWIPE_DISTANCE = 40

/**
 * How long the wheel must go quiet before the next event counts as a new gesture.
 *
 * A trackpad flick keeps emitting inertial events for far longer than one event interval. Stamping
 * every event, not only the ones that move a slide, is what makes one flick advance exactly one
 * slide instead of running to the end of the carousel. 170ms keeps one flick to one slide while
 * letting a deliberate second flick register without waiting out the animation.
 */
const WHEEL_GESTURE_GAP_MS = 170

/**
 * Moves a carousel on a horizontal trackpad swipe or a touch swipe.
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

  const viewportRef = useCallback((element: HTMLDivElement | null) => {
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

      // The rest of this flick belongs to the slide it already moved.
      if (!isNewGesture) {
        return
      }

      change(Math.min(total - 1, Math.max(0, current + (event.deltaX > 0 ? 1 : -1))))
    }

    element.addEventListener('wheel', onWheel, { passive: false })
    detach.current = () => element.removeEventListener('wheel', onWheel)
  }, [])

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

  return { viewportRef, onTouchStart, onTouchEnd }
}

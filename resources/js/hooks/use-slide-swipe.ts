import { useCallback, useRef } from 'react'
import type { TouchEvent } from 'react'

/** A swipe shorter than this is a scroll that drifted sideways, not a slide change. */
const SWIPE_DISTANCE = 40

/**
 * A trackpad streams its events about every 16ms. A pause this long ends the flick.
 *
 * This is what makes a second flick work immediately: the decision is taken from the stream itself,
 * not from a timer that would have to expire first.
 */
const STREAM_GAP_MS = 45

/**
 * A push this strong out of a decayed tail starts a new flick, even mid-inertia.
 *
 * Inertia decays, so two flicks in quick succession never overlap in shape: the first one's events
 * are already small by the time the second one begins with a large one.
 */
const PUSH_MIN = 40

/** Magnitude at or below this is the tail end of a flick's inertia, not a fresh push. */
const TAIL_MAX = 12

/**
 * Moves a carousel on a horizontal trackpad flick or a touch swipe.
 *
 * One flick is one slide: the inertia that follows it is the same flick, so it must not walk the
 * carousel to the end. What separates one flick from two is the shape of the wheel stream — a gap,
 * or a large push out of a tail that had gone quiet — rather than a cooldown. A cooldown would have
 * to be waited out, and a reader flicking at their own pace must never be told to wait.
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

  const lastAt = useRef(0)
  const lastMagnitude = useRef(0)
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
      const magnitude = Math.abs(event.deltaX)
      const isNewFlick =
        now - lastAt.current > STREAM_GAP_MS ||
        (lastMagnitude.current <= TAIL_MAX && magnitude >= PUSH_MIN)

      lastAt.current = now
      lastMagnitude.current = magnitude

      // Every later event of this flick belongs to the slide it already moved.
      if (isNewFlick) {
        change(Math.min(total - 1, Math.max(0, current + (event.deltaX > 0 ? 1 : -1))))
      }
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

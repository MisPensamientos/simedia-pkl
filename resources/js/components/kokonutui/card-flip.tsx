"use client";

/**
 * @author: @dorianbaffier
 * @description: Flick Card
 * @version: 2.0.0
 * @date: 2026-10-14
 * @license: MIT
 * @website: https://kokonutui.com
 * @github: https://github.com/kokonut-labs/kokonutui
 *
 * Local changes: the demo ticket faces, the light band, the pointer tilt, the drag-to-turn and the
 * spring are gone. The card is still — it never follows the cursor and never overshoots — and one
 * CSS transition turns it between its two faces. The two faces sit on the same plane: no stacked
 * slices behind them and no shadow under them, so it reads as one card, not a pile. Raw colours are
 * replaced by project tokens.
 *
 * The turn respects `prefers-reduced-motion` through `motion-reduce:transition-none`, so the face
 * changes at once for a reader who asked for less movement.
 */

import { type CSSProperties, type KeyboardEvent, type ReactNode, useId, useState } from "react";
import { cn } from "@/lib/utils";

// A press that starts on a control is that control's: the card only turns when it starts on the card.
const INTERACTIVE =
  'button, a, input, select, textarea, label, [role="button"], [role="option"], [role="listbox"], [role="combobox"], [role="menuitem"], [data-slot="select-content"], [data-slot="select-item"]';

type Axis = "x" | "y";

export interface CardFlipProps {
  /** Front face. */
  front: ReactNode;
  /** Back face. */
  back: ReactNode;
  /** Controlled side: true shows the back. */
  flipped?: boolean;
  /** Starting side when uncontrolled. */
  defaultFlipped?: boolean;
  /** Called when a click or key turns the card to the other side. */
  onFlippedChange?: (flipped: boolean) => void;
  /** "y" spins left and right like a coin, "x" tumbles top over bottom. */
  axis?: Axis;
  /** Accessible name of the card. */
  label?: string;
  className?: string;
  /** Classes for both faces, such as background, border and radius. */
  faceClassName?: string;
  /** Outer box, when the caller sizes the card from its content ratio. */
  style?: CSSProperties;
}

export default function CardFlip({
  front,
  back,
  flipped,
  defaultFlipped = false,
  onFlippedChange,
  axis = "y",
  label = "Card",
  className,
  faceClassName,
  style,
}: CardFlipProps) {
  const isControlled = flipped !== undefined;
  const [internalFlipped, setInternalFlipped] = useState(defaultFlipped);
  const isFlipped = isControlled ? flipped : internalFlipped;
  const hintId = useId();

  const turn = () => {
    const next = !isFlipped;

    if (!isControlled) {
      setInternalFlipped(next);
    }

    onFlippedChange?.(next);
  };

  const onClick = (e: React.MouseEvent<HTMLDivElement>) => {
    const target = e.target as Node;

    // Portalled popups (e.g. Base UI Select/Popover/Dialog) bubble through the React tree even
    // though they live outside the card DOM; ignore clicks that originated outside this card.
    if (!e.currentTarget.contains(target)) {
      return;
    }

    if ((target as Element).closest(INTERACTIVE)) {
      return;
    }

    turn();
  };

  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.target !== e.currentTarget) {
      return;
    }

    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      turn();
    }
  };

  const face = cn(
    "absolute inset-0 overflow-hidden rounded-xl [backface-visibility:hidden]",
    "border border-border bg-card text-card-foreground",
    faceClassName
  );

  const rotate = axis === "y" ? "rotateY" : "rotateX";

  return (
    // biome-ignore lint/a11y/useSemanticElements: a labelled card whose faces hold their own content, not a plain button
    // biome-ignore lint/a11y/noNoninteractiveElementInteractions: a click and Enter or Space turn the card
    <div
      aria-describedby={hintId}
      aria-label={label}
      aria-roledescription="flip card"
      className={cn(
        "relative w-full cursor-pointer select-none rounded-xl outline-hidden [perspective:1100px]",
        "focus-visible:ring-ring focus-visible:ring-2",
        className
      )}
      style={style}
      onClick={onClick}
      onKeyDown={onKeyDown}
      role="group"
      // biome-ignore lint/a11y/noNoninteractiveTabindex: Enter and Space turn the card while it has focus
      tabIndex={0}
    >
      <div
        className="relative h-full w-full transition-transform duration-500 ease-out [transform-style:preserve-3d] motion-reduce:transition-none"
        style={{ transform: `${rotate}(${isFlipped ? 180 : 0}deg)` }}
      >
        <div
          aria-hidden={isFlipped || undefined}
          className={face}
          inert={isFlipped}
        >
          {front}
        </div>

        <div
          aria-hidden={!isFlipped || undefined}
          className={face}
          inert={!isFlipped}
          style={{ transform: `${rotate}(180deg)` }}
        >
          {back}
        </div>
      </div>

      <span className="sr-only" id={hintId}>
        Showing the {isFlipped ? "back" : "front"}. Press Enter or Space, or
        click, to turn it over.
      </span>
    </div>
  );
}

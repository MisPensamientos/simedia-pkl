/**
 * Stages of the generated draft, and the progress each one reports.
 *
 * The model does not report internal progress, so the bar is computed from the stages that have
 * finished. Nothing here touches React, so the rules can be read on their own.
 *
 * shortcut: generation is simulated on a timer; replace it with POST /contents/{id}/generations
 * and POST /contents/{id}/image-generations/batches once the create endpoint exists.
 */

export type AiProcessStageId = 'reading' | 'sending' | 'writing' | 'images' | 'applying'

export const AI_PROCESS_STAGES: { id: AiProcessStageId; label: string }[] = [
  { id: 'reading', label: 'Reading the source' },
  { id: 'sending', label: 'Sending it to the model' },
  { id: 'writing', label: 'Writing the copy' },
  { id: 'images', label: 'Drawing the slide images' },
  { id: 'applying', label: 'Saving to the draft' }
]

export const aiProcessStages = (imageSource?: 'ai' | 'google_image'): { id: AiProcessStageId; label: string }[] =>
  AI_PROCESS_STAGES.map((stage) =>
    stage.id === 'images' && imageSource === 'google_image'
      ? { ...stage, label: 'Finding & matching Google images' }
      : stage
  )

/** Percentage from finished stages only; not a time estimate. */
export const aiProcessProgress = (
  stageIndex: number,
  imageProgress?: { completed: number; total: number } | null
): number => {
  const base = Math.min(Math.max(stageIndex, 0), AI_PROCESS_STAGES.length)
  const sub =
    base === 3 && imageProgress && imageProgress.total > 0
      ? Math.min(imageProgress.completed, imageProgress.total) / imageProgress.total
      : 0

  return Math.round(((base + sub) / AI_PROCESS_STAGES.length) * 100)
}

/** Slide count is a generated draft's own choice: one cover plus up to four slides. */
export const MAX_SLIDES = 5

/** Keeps a typed count inside 1..MAX_SLIDES; empty input stays empty so the field can be cleared. */
export const clampSlideCount = (raw: string): string => {
  const digits = raw.replace(/[^\d]/g, '')

  if (!digits) {
    return ''
  }

  return String(Math.min(Math.max(Number.parseInt(digits, 10), 1), MAX_SLIDES))
}

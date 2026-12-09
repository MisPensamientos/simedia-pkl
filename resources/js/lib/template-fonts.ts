export type TemplateFontOption = {
  id: string
  label: string
  category: 'Sans' | 'Display' | 'Serif' | 'Mono'
  css: string
}

export const TEMPLATE_FONTS: readonly TemplateFontOption[] = [
  {
    id: 'archivo',
    label: 'Archivo',
    category: 'Sans',
    css: "'Archivo Variable', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'plus-jakarta-sans',
    label: 'Plus Jakarta Sans',
    category: 'Sans',
    css: "'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'inter',
    label: 'Inter',
    category: 'Sans',
    css: "'Inter Variable', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'montserrat',
    label: 'Montserrat',
    category: 'Sans',
    css: "'Montserrat', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'poppins',
    label: 'Poppins',
    category: 'Sans',
    css: "'Poppins', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'oswald',
    label: 'Oswald',
    category: 'Display',
    css: "'Oswald', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'space-grotesk',
    label: 'Space Grotesk',
    category: 'Display',
    css: "'Space Grotesk', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'fredoka',
    label: 'Fredoka',
    category: 'Display',
    css: "'Fredoka', ui-sans-serif, system-ui, sans-serif"
  },
  {
    id: 'newsreader',
    label: 'Newsreader',
    category: 'Serif',
    css: "'Newsreader Variable', ui-serif, Georgia, serif"
  },
  {
    id: 'playfair-display',
    label: 'Playfair Display',
    category: 'Serif',
    css: "'Playfair Display', ui-serif, Georgia, serif"
  },
  {
    id: 'merriweather',
    label: 'Merriweather',
    category: 'Serif',
    css: "'Merriweather', ui-serif, Georgia, serif"
  },
  {
    id: 'jetbrains-mono',
    label: 'JetBrains Mono',
    category: 'Mono',
    css: "'JetBrains Mono Variable', ui-monospace, SFMono-Regular, monospace"
  }
] as const

const FONT_MAP = new Map<string, TemplateFontOption>(TEMPLATE_FONTS.map((font) => [font.id, font]))

export const getTemplateFont = (id?: string | null): TemplateFontOption | null =>
  id ? (FONT_MAP.get(id) ?? null) : null

export const resolveTemplateFontCss = (id?: string | null): string | undefined =>
  getTemplateFont(id)?.css

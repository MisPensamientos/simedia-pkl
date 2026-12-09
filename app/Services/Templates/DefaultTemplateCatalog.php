<?php

namespace App\Services\Templates;

class DefaultTemplateCatalog
{
    public function __construct(
        private TemplateHtmlSanitizer $sanitizer,
        private RegionalTemplateCatalog $regional,
    ) {}

    /**
     * @return list<array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}>
     */
    public function all(): array
    {
        $presets = [
            ['simedia-portal-pine', 'Media Portal Clean — Pine', 'Green news label and footer frame, for stories that sit close to the brand.', 'Single Image', 'oklch(0.61 0.134 161)', 'oklch(0.35 0.09 161)', 'oklch(0.27 0.06 161 / 55%)'],
            ['simedia-portal-ink', 'Media Portal Clean — Ink', 'A blue frame that reads as broadcast rather than newspaper.', 'Single Image', 'oklch(0.55 0.12 250)', 'oklch(0.32 0.08 250)', 'oklch(0.24 0.05 250 / 55%)'],
            ['simedia-portal-ember', 'Media Portal Clean — Ember', 'A warm frame for features and human-interest stories.', 'Single Image', 'oklch(0.63 0.17 45)', 'oklch(0.38 0.11 45)', 'oklch(0.28 0.07 45 / 55%)'],
            ['simedia-single-halftone', 'Economy Halftone', 'A tighter copy block over the photo, for stories that lead with the picture.', 'Single Image', 'oklch(0.6 0.118 184.704)', 'oklch(0.34 0.07 184.704)', 'oklch(0.26 0.05 184.704 / 55%)'],
            ['simedia-single-mono', 'Quiet Editorial', 'Neutral accent with emphasis on the copy.', 'Single Image', 'oklch(0.398 0.07 227.392)', 'oklch(0.28 0.05 227.392)', 'oklch(0.22 0.03 227.392 / 55%)'],
            ['simedia-carousel-newsroom', 'Newsroom Carousel', 'Cover, three to five content slides, and a consistent closing slide.', 'Carousel', 'oklch(0.61 0.134 161)', 'oklch(0.35 0.09 161)', 'oklch(0.27 0.06 161 / 55%)'],
            ['simedia-carousel-broadcast', 'Warm Broadcast', 'A warm accent with the footer reversed, so the handle carries the frame.', 'Carousel', 'oklch(0.828 0.189 84.429)', 'oklch(0.44 0.11 84.429)', 'oklch(0.3 0.08 84.429 / 55%)'],
            ['simedia-carousel-evening', 'Evening Feature', 'Neutral accent with emphasis on the copy.', 'Carousel', 'oklch(0.627 0.265 303.9)', 'oklch(0.36 0.14 303.9)', 'oklch(0.26 0.09 303.9 / 55%)'],
        ];

        $templates = array_map(fn (array $preset): array => $this->portal(...$preset), $presets);
        $templates[] = $this->instaDeck();

        return [...$templates, ...$this->regional->all()];
    }

    /**
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function portal(string $slug, string $name, string $description, string $contentType, string $accent, string $tag, string $footer): array
    {
        $footerLabel = $contentType === 'Carousel' ? 'Geser' : 'Geser';
        $html = <<<HTML
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-grid">
    <div class="tpl-spacer" aria-hidden="true"></div>
    <div class="tpl-copy">
      <span class="tpl-badge" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <p class="tpl-headline" data-slot="headline">{{headline}}</p>
      <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
      <div class="tpl-cta-bar" data-part="panel">
        <span class="tpl-cta-label">Simpan &amp; Bagikan</span>
        <span class="tpl-cta-arrow" aria-hidden="true"><svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg></span>
      </div>
    </div>
    <div class="tpl-footer-row">
      <div class="tpl-footer-bar" data-part="footer">
        <span class="tpl-footer-cta">
          <span class="tpl-footer-label">{$footerLabel}</span>
          <span class="tpl-footer-arrow" data-part="ornament" aria-hidden="true"><svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg></span>
        </span>
        <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
      </div>
    </div>
  </div>
</div>
HTML;

        $css = <<<CSS
.tpl-root { position: absolute; inset: 0; overflow: hidden; color: #fafafa; box-sizing: border-box; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,0.92) 0%, rgba(0,0,0,0.6) 32%, rgba(0,0,0,0.12) 62%, rgba(0,0,0,0) 82%); }
.tpl-source { position: absolute; top: 2.2%; right: 4%; z-index: 20; max-width: 70%; font-size: 1.65cqw; line-height: 1.2; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; text-align: right; color: rgba(255,255,255,0.85); }
.tpl-grid { position: relative; z-index: 10; display: grid; grid-template-rows: minmax(0, 1fr) auto 12%; width: 100%; height: 100%; box-sizing: border-box; }
.tpl-copy { padding: 0 7% 1.2cqw; min-width: 0; display: flex; flex-direction: column; align-items: flex-start; box-sizing: border-box; }
.tpl-badge { display: inline-flex; width: fit-content; align-items: center; background-color: {$tag}; color: #fafafa; border: 1px solid {$accent}; font-size: 2.1cqw; font-weight: 700; letter-spacing: 0.06em; line-height: 1; padding: 1.3cqw 2.8cqw; border-radius: 999px; white-space: nowrap; text-transform: uppercase; box-sizing: border-box; }
.tpl-headline { margin: 3.6cqw 0 0 0; width: 100%; font-weight: 800; color: #fafafa; font-size: calc(8.1cqw * var(--simedia-headline-scale, 1)); letter-spacing: -0.02em; line-height: 1.09; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 1.8cqw 0 0 0; width: 100%; font-weight: 400; color: #ffffff; font-size: calc(2.75cqw * var(--simedia-body-scale, 1)); line-height: 1.42; text-align: justify; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-cta-bar { display: none; width: 100%; align-items: center; justify-content: space-between; margin-top: 2.2cqw; padding: 1.8cqw 2.4cqw; border-radius: 0.9cqw; background-color: {$accent}; color: #fafafa; box-sizing: border-box; }
.tpl-cta-label { font-size: 2.2cqw; font-weight: 700; line-height: 1; }
.tpl-cta-arrow { display: inline-flex; align-items: center; justify-content: center; width: 3.3cqw; height: 3.3cqw; flex-shrink: 0; }
.tpl-cta-arrow svg { width: 65%; height: 65%; }
.tpl-footer-row { position: relative; z-index: 10; display: grid; grid-template-rows: 24% 44% 32%; }
.tpl-footer-bar { grid-row: 2; margin: 0 7%; padding: 0 2.9cqw 0 2.3cqw; display: flex; align-items: center; justify-content: space-between; gap: 1.6cqw; box-sizing: border-box; font-size: 1.95cqw; border: 1px solid {$accent}; background-color: {$footer}; color: #fafafa; }
.tpl-footer-cta { display: inline-flex; min-width: 0; align-items: center; gap: 1.6cqw; font-weight: 500; white-space: nowrap; line-height: 1; }
.tpl-footer-arrow { display: inline-flex; flex-shrink: 0; align-items: center; justify-content: center; width: 3.3cqw; height: 3.3cqw; border-radius: 999px; background-color: #ffffff; color: #000000; }
.tpl-footer-arrow svg { width: 55%; height: 55%; }
.tpl-handle { font-weight: 600; white-space: nowrap; line-height: 1; color: #fafafa; }
[data-role="content"] .tpl-badge { display: none; }
[data-role="content"] .tpl-headline { margin-top: 0; font-size: calc(7cqw * var(--simedia-headline-scale, 1)); letter-spacing: -0.04em; }
[data-role="content"] .tpl-opening { margin-top: 2.4cqw; }
[data-role="cta"] .tpl-grid { grid-template-rows: minmax(0, 1fr) auto; }
[data-role="cta"] .tpl-copy { padding: 0 7% 7%; }
[data-role="cta"] .tpl-badge { display: none; }
[data-role="cta"] .tpl-footer-row { display: none; }
[data-role="cta"] .tpl-headline { margin-top: 0; font-size: calc(7cqw * var(--simedia-headline-scale, 1)); line-height: 1.05; letter-spacing: -0.04em; }
[data-role="cta"] .tpl-opening { margin-top: 1.8cqw; text-align: left; }
[data-role="cta"] .tpl-cta-bar { display: flex; }
CSS;

        return $this->entry($slug, $name, $description, $contentType, $accent, $tag, $footer, $html, $css);
    }

    /**
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function instaDeck(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-card" data-part="card">
    <span class="tpl-badge" data-slot="category" data-hide-if-empty="true">{{category}}</span>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
    <div class="tpl-pills" aria-hidden="true">
      <span class="tpl-pill"><svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path></svg>Simpan</span>
      <span class="tpl-pill"><svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"></path><path d="m22 2-7 20-4-9-9-4 20-7z"></path></svg>Bagikan</span>
      <span class="tpl-pill"><svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>Notifikasi</span>
    </div>
    <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; z-index: 10; overflow: hidden; box-sizing: border-box; }
.tpl-source { position: absolute; top: 2.2%; right: 4%; z-index: 20; max-width: 70%; font-size: 1.65cqw; line-height: 1.2; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; text-align: right; color: rgba(255,255,255,0.85); }
.tpl-card { position: absolute; left: 4%; right: 4%; bottom: 9%; max-height: 72%; display: flex; flex-direction: column; overflow: visible; background-color: #ffffff; color: #000000; padding: 4.5cqw; box-sizing: border-box; }
.tpl-badge { display: inline-flex; width: fit-content; align-items: center; background-color: #101010; color: #ffffff; font-size: 2cqw; font-weight: 700; letter-spacing: 0.08em; line-height: 1; padding: 1cqw 2.2cqw; margin-bottom: 2cqw; text-transform: uppercase; white-space: nowrap; box-sizing: border-box; }
.tpl-headline { margin: 0; font-size: calc(8.2cqw * var(--simedia-headline-scale, 1)); font-weight: 600; line-height: 1.02; letter-spacing: -0.035em; color: #000000; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 2.4cqw 0 0 0; font-size: calc(2.75cqw * var(--simedia-body-scale, 1)); line-height: 1.38; color: #000000; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-opening[data-slot-hidden="true"] { display: none; }
.tpl-pills { display: none; flex-wrap: wrap; gap: 2cqw; margin-top: 3cqw; }
.tpl-pill { display: inline-flex; align-items: center; justify-content: center; gap: 1.2cqw; border-radius: 999px; border: 1px solid rgba(0,0,0,0.7); padding: 2cqw 3cqw; font-size: 2.35cqw; font-weight: 600; line-height: 1; color: #000000; }
.tpl-pill svg { width: 3.1cqw; height: 3.1cqw; flex-shrink: 0; }
.tpl-handle { margin: 3cqw 0 0 auto; font-size: 2.4cqw; font-weight: 800; letter-spacing: -0.02em; line-height: 1; text-transform: uppercase; color: #000000; }
[data-role="cta"] .tpl-pills { display: flex; }
CSS;

        $entry = $this->entry('simedia-carousel-instadeck', 'Editorial Card', 'White editorial cards over a full-bleed photo.', 'Carousel', 'oklch(0 0 0)', 'oklch(0 0 0)', 'oklch(0 0 0 / 45%)', $html, $css, [
            'category' => false,
            'headline' => true,
            'opening' => false,
            'handle' => true,
            'source' => true,
        ]);

        $entry['config']['roles'] = [
            'cover' => ['slots' => ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => true]],
            'content' => ['slots' => ['category' => false, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => true]],
            'cta' => ['slots' => ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => false]],
        ];

        return $entry;
    }

    /**
     * @param  array<string, bool>|null  $slots
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function entry(string $slug, string $name, string $description, string $contentType, string $accent, string $tag, string $footer, string $html, string $css, ?array $slots = null): array
    {
        return [
            'slug' => $slug,
            'name' => $name,
            'description' => $description,
            'content_type' => $contentType,
            'config' => [
                'frames' => ['cover' => null, 'content' => null, 'cta' => null],
                'colors' => [
                    'accent' => $accent,
                    'tag' => $tag,
                    'ink' => 'oklch(0.98 0 0)',
                    'footer' => $footer,
                    'scrim' => 'linear-gradient(to top, rgba(0,0,0,0.92), rgba(0,0,0,0))',
                    'scrimOpacity' => 80,
                ],
                'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
                'slots' => $slots ?? ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => true],
                'html' => $this->sanitizer->sanitizeHtml($html),
                'css' => $this->sanitizer->sanitizeAndScopeCss($css),
            ],
        ];
    }
}

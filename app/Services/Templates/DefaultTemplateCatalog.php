<?php

namespace App\Services\Templates;

class DefaultTemplateCatalog
{
    public function __construct(private TemplateHtmlSanitizer $sanitizer) {}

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

        return $templates;
    }

    /**
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function portal(string $slug, string $name, string $description, string $contentType, string $accent, string $tag, string $footer): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <span class="tpl-source" data-slot="source">{{source}}</span>
  <section class="tpl-panel" data-part="panel">
    <div class="tpl-copy">
      <span class="tpl-badge" data-slot="category">{{category}}</span>
      <h1 class="tpl-headline" data-slot="headline">{{headline}}</h1>
      <p class="tpl-opening" data-slot="opening">{{opening}}</p>
    </div>
    <div class="tpl-footer" data-part="footer">
      <span class="tpl-footer-action">Baca selengkapnya</span>
      <span class="tpl-handle" data-slot="handle">{{handle}}</span>
    </div>
  </section>
</div>
HTML;

        $css = <<<CSS
.tpl-root { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: flex-end; overflow: hidden; color: #ffffff; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,0.9) 0%, rgba(0,0,0,0.55) 38%, rgba(0,0,0,0.08) 68%, transparent 82%); }
.tpl-source { position: absolute; top: 4cqw; right: 5cqw; font-size: 2.1cqw; line-height: 1.2; letter-spacing: 0.05em; text-transform: uppercase; color: rgba(255,255,255,0.78); }
.tpl-panel { position: relative; box-sizing: border-box; margin: 0 5cqw 5cqw; padding: 5.4cqw 5.4cqw 4.6cqw; border-radius: 3cqw; border-top: 0.7cqw solid {$accent}; background: linear-gradient(180deg, rgba(8,12,16,0.88), rgba(8,12,16,0.74)); }
.tpl-copy { display: flex; flex-direction: column; gap: 2.3cqw; }
.tpl-badge { align-self: flex-start; padding: 1cqw 2.2cqw; border-radius: 999px; background: {$tag}; color: #ffffff; font-size: 2.1cqw; line-height: 1.2; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
.tpl-headline { margin: 0; font-size: 6.8cqw; line-height: 1.06; font-weight: 800; color: #ffffff; }
.tpl-opening { margin: 0; font-size: 2.9cqw; line-height: 1.45; color: rgba(255,255,255,0.8); }
.tpl-footer { display: flex; align-items: center; justify-content: space-between; gap: 2cqw; margin-top: 3.6cqw; padding-top: 2.4cqw; border-top: 0.3cqw solid rgba(255,255,255,0.22); background: {$footer}; font-size: 2.1cqw; line-height: 1.2; color: rgba(255,255,255,0.78); }
.tpl-footer-action { font-weight: 600; color: {$accent}; }
.tpl-handle { font-weight: 700; color: #ffffff; }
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
  <div class="tpl-scrim" aria-hidden="true"></div>
  <span class="tpl-source" data-slot="source">{{source}}</span>
  <section class="tpl-card" data-part="card">
    <span class="tpl-badge" data-slot="category">{{category}}</span>
    <h1 class="tpl-headline" data-slot="headline">{{headline}}</h1>
    <p class="tpl-opening" data-slot="opening">{{opening}}</p>
    <div class="tpl-card-footer" data-part="footer">
      <span class="tpl-handle" data-slot="handle">{{handle}}</span>
    </div>
  </section>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 6cqw; box-sizing: border-box; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,0.62), rgba(0,0,0,0.08)); }
.tpl-source { position: absolute; top: 4cqw; right: 5cqw; font-size: 2.1cqw; line-height: 1.2; letter-spacing: 0.05em; text-transform: uppercase; color: rgba(255,255,255,0.82); }
.tpl-card { position: relative; box-sizing: border-box; width: 88%; padding: 7cqw 6.5cqw; border-radius: 1.6cqw; background: #f7f3e8; color: #101010; box-shadow: 0 2.4cqw 6cqw rgba(0,0,0,0.36); }
.tpl-badge { display: inline-block; padding: 0.9cqw 2.1cqw; background: #101010; color: #ffffff; font-size: 2.1cqw; line-height: 1.2; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
.tpl-headline { margin: 3cqw 0 0; font-size: 6.2cqw; line-height: 1.08; font-weight: 800; color: #101010; }
.tpl-opening { margin: 2.2cqw 0 0; font-size: 2.9cqw; line-height: 1.45; color: rgba(16,16,16,0.7); }
.tpl-card-footer { display: flex; justify-content: flex-end; margin-top: 4cqw; padding-top: 2.2cqw; border-top: 0.3cqw solid rgba(16,16,16,0.18); }
.tpl-handle { font-size: 2.1cqw; line-height: 1.2; font-weight: 700; color: #101010; }
CSS;

        return $this->entry('simedia-carousel-instadeck', 'Editorial Card', 'White editorial cards over a full-bleed photo.', 'Carousel', 'oklch(0 0 0)', 'oklch(0 0 0)', 'oklch(0 0 0 / 45%)', $html, $css);
    }

    /**
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function entry(string $slug, string $name, string $description, string $contentType, string $accent, string $tag, string $footer, string $html, string $css): array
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
                'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => true],
                'html' => $this->sanitizer->sanitizeHtml($html),
                'css' => $this->sanitizer->sanitizeAndScopeCss($css),
            ],
        ];
    }
}

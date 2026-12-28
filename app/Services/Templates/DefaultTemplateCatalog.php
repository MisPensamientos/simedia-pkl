<?php

namespace App\Services\Templates;

class DefaultTemplateCatalog
{
    public function __construct(
        private TemplateHtmlSanitizer $sanitizer,
    ) {}

    /**
     * Ten distinctive editorial templates designed with clean typography, generous negative space,
     * and material-driven palettes (no purple/neon AI clutter).
     *
     * @return list<array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}>
     */
    public function all(): array
    {
        return [
            $this->swissMonolith(),
            $this->jhonlinEditorial(),
            $this->nocturneCinema(),
            $this->paperBroadsheet(),
            $this->cobaltDispatch(),
            $this->terracottaFeature(),
            $this->brutalistIndex(),
            $this->splitDossier(),
            $this->botanicalCalm(),
            $this->obsidianMagazine(),
        ];
    }

    /** 1. Swiss Monolith — Clean Swiss grid, crisp white lower sheet, hairline rule, Plus Jakarta Sans. */
    private function swissMonolith(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-sheet" data-part="card">
    <div class="tpl-meta-row">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; box-sizing: border-box; }
.tpl-source { position: absolute; top: 3%; right: 4.5%; z-index: 20; font-size: 1.65cqw; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(255,255,255,0.92); background: rgba(17,24,39,0.55); padding: 0.9cqw 1.8cqw; border-radius: 0.4cqw; }
.tpl-sheet { position: absolute; left: 0; right: 0; bottom: 0; z-index: 10; background: #ffffff; color: #111827; padding: 5.5cqw 6.5cqw 6cqw; border-top: 2px solid #111827; box-sizing: border-box; }
.tpl-meta-row { display: flex; align-items: center; justify-content: space-between; gap: 2cqw; padding-bottom: 2.2cqw; margin-bottom: 2.6cqw; border-bottom: 1px solid #e5e7eb; }
.tpl-cat { font-size: 1.9cqw; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #111827; }
.tpl-handle { font-size: 1.9cqw; font-weight: 500; color: #6b7280; }
.tpl-headline { margin: 0; font-size: calc(6.8cqw * var(--simedia-headline-scale, 1)); font-weight: 800; line-height: 1.08; letter-spacing: -0.03em; color: #111827; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 2.2cqw 0 0 0; font-size: calc(2.6cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: #374151; overflow-wrap: break-word; text-wrap: pretty; }
[data-role="content"] .tpl-sheet { top: 28%; display: flex; flex-direction: column; justify-content: center; }
[data-role="cta"] .tpl-sheet { top: 20%; display: flex; flex-direction: column; justify-content: center; background: #111827; color: #ffffff; border-top-color: #111827; }
[data-role="cta"] .tpl-meta-row { border-bottom-color: rgba(255,255,255,0.2); }
[data-role="cta"] .tpl-cat, [data-role="cta"] .tpl-headline { color: #ffffff; }
[data-role="cta"] .tpl-handle, [data-role="cta"] .tpl-opening { color: #d1d5db; }
CSS;

        return $this->entry('taste-swiss-monolith', 'Swiss Monolith', 'Clean Swiss white sheet anchored below the photo with crisp grotesk typography and a single hairline divider.', 'Single Image', '#111827', '#111827', '#ffffff', $html, $css);
    }

    /** 2. Jhonlin Editorial — Deep emerald corporate magazine framing with Playfair Display serif. */
    private function jhonlinEditorial(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <div class="tpl-topbar">
    <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
    <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  </div>
  <div class="tpl-body">
    <div class="tpl-accent" aria-hidden="true"></div>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
  </div>
  <div class="tpl-footer" data-part="footer">
    <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    <span class="tpl-swipe">Geser <svg viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg></span>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; color: #f7f5f0; box-sizing: border-box; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(7,46,39,0.96) 0%, rgba(11,79,67,0.72) 38%, rgba(7,46,39,0.12) 70%, rgba(7,46,39,0.35) 100%); }
.tpl-topbar { position: absolute; top: 4.5%; left: 6%; right: 6%; z-index: 15; display: flex; align-items: center; justify-content: space-between; gap: 2cqw; }
.tpl-cat { font-size: 1.95cqw; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #f7f5f0; border-bottom: 2px solid #34d399; padding-bottom: 0.8cqw; }
.tpl-source { font-size: 1.65cqw; font-weight: 500; letter-spacing: 0.04em; color: rgba(247,245,240,0.82); text-transform: uppercase; }
.tpl-body { position: absolute; left: 6%; right: 6%; bottom: 13.5%; z-index: 15; display: flex; flex-direction: column; gap: 2.2cqw; }
.tpl-accent { width: 9cqw; height: 0.55cqw; background: #34d399; }
.tpl-headline { margin: 0; font-family: 'Playfair Display', 'Merriweather', serif; font-size: calc(7.4cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.08; letter-spacing: -0.015em; color: #ffffff; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-size: calc(2.65cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: rgba(247,245,240,0.9); overflow-wrap: break-word; text-wrap: pretty; }
.tpl-footer { position: absolute; left: 0; right: 0; bottom: 0; height: 9.5%; z-index: 15; padding: 0 6%; display: flex; align-items: center; justify-content: space-between; background: #072e27; border-top: 1px solid rgba(52,211,153,0.35); box-sizing: border-box; }
.tpl-handle { font-size: 2.05cqw; font-weight: 700; letter-spacing: 0.02em; color: #f7f5f0; }
.tpl-swipe { display: inline-flex; align-items: center; gap: 1cqw; font-size: 1.9cqw; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #34d399; }
.tpl-swipe svg { width: 2.6cqw; height: 2.6cqw; }
[data-role="cta"] .tpl-swipe { display: none; }
CSS;

        return $this->entry('taste-jhonlin-emerald', 'Jhonlin Editorial', 'Deep emerald corporate magazine framing with Playfair Display serif headlines and a clean swipe bar.', 'Carousel', '#0B4F43', '#072E27', '#072E27', $html, $css);
    }

    /** 3. Nocturne Cinema — Full-bleed dark editorial photo with Space Grotesk typography. */
    private function nocturneCinema(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-content">
    <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
    <div class="tpl-foot">
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Space Grotesk', 'Inter', sans-serif; color: #f4f4f5; box-sizing: border-box; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(9,9,11,0.95) 0%, rgba(9,9,11,0.68) 36%, rgba(9,9,11,0.08) 68%, rgba(9,9,11,0.22) 100%); }
.tpl-source { position: absolute; top: 4%; right: 6%; z-index: 15; font-size: 1.65cqw; font-weight: 500; letter-spacing: 0.08em; text-transform: uppercase; color: rgba(244,244,245,0.75); }
.tpl-content { position: absolute; left: 6.5%; right: 6.5%; bottom: 6.5%; z-index: 15; display: flex; flex-direction: column; gap: 2.2cqw; }
.tpl-cat { font-size: 1.95cqw; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #a1a1aa; }
.tpl-headline { margin: 0; font-size: calc(8.1cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.03; letter-spacing: -0.035em; color: #ffffff; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-family: 'Inter', sans-serif; font-size: calc(2.7cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: #d4d4d8; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-foot { margin-top: 1.2cqw; padding-top: 2.2cqw; border-top: 1px solid rgba(255,255,255,0.22); display: flex; align-items: center; justify-content: space-between; }
.tpl-handle { font-size: 2cqw; font-weight: 600; color: #f4f4f5; letter-spacing: 0.02em; }
CSS;

        return $this->entry('taste-nocturne-cinema', 'Nocturne Cinema', 'Full-bleed cinematic photography paired with bold Space Grotesk headlines and a calm monochrome scrim.', 'Carousel', '#18181B', '#27272A', '#09090B', $html, $css);
    }

    /** 4. Paper Broadsheet — Warm newsprint top header with Merriweather serif and inset frame. */
    private function paperBroadsheet(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-header" data-part="card">
    <div class="tpl-masthead">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
  </div>
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Inter', sans-serif; box-sizing: border-box; }
.tpl-header { position: absolute; top: 0; left: 0; right: 0; z-index: 15; background: #f4f0e8; color: #1c1917; padding: 5.5cqw 6.5cqw 5cqw; border-bottom: 2px solid #1c1917; box-sizing: border-box; }
.tpl-masthead { display: flex; align-items: center; justify-content: space-between; gap: 2cqw; padding-bottom: 1.8cqw; margin-bottom: 2.2cqw; border-bottom: 1px solid #d6d0c4; }
.tpl-cat { font-size: 1.85cqw; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #7c2d12; }
.tpl-handle { font-size: 1.85cqw; font-weight: 600; color: #57534e; }
.tpl-headline { margin: 0; font-family: 'Merriweather', 'Playfair Display', serif; font-size: calc(6.2cqw * var(--simedia-headline-scale, 1)); font-weight: 900; line-height: 1.15; letter-spacing: -0.02em; color: #1c1917; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 2cqw 0 0 0; font-size: calc(2.55cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: #44403c; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-source { position: absolute; right: 4.5%; bottom: 3.5%; z-index: 20; font-size: 1.6cqw; font-weight: 600; letter-spacing: 0.05em; text-transform: uppercase; color: #f4f0e8; background: rgba(28,25,23,0.72); padding: 0.8cqw 1.8cqw; }
[data-role="content"] .tpl-header { bottom: 0; display: flex; flex-direction: column; justify-content: center; border-bottom: none; }
CSS;

        return $this->entry('taste-paper-broadsheet', 'Paper Broadsheet', 'Contemporary print-newspaper header on warm newsprint paper with Merriweather serif headline above the photograph.', 'Carousel', '#7C2D12', '#1C1917', '#F4F0E8', $html, $css);
    }

    /** 5. Cobalt Dispatch — Crisp broadcast blue news card with asymmetric left accent bar. */
    private function cobaltDispatch(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-box" data-part="card">
    <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
    <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Montserrat', 'Inter', sans-serif; box-sizing: border-box; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(10,25,56,0.85) 0%, rgba(10,25,56,0.18) 55%, rgba(10,25,56,0) 100%); }
.tpl-source { position: absolute; top: 3.5%; left: 5.5%; z-index: 20; font-size: 1.65cqw; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: rgba(255,255,255,0.92); }
.tpl-box { position: absolute; left: 5.5%; right: 5.5%; bottom: 5.5%; z-index: 15; background: #12326b; color: #ffffff; padding: 4.8cqw 5.2cqw; border-left: 1.4cqw solid #38bdf8; box-sizing: border-box; display: flex; flex-direction: column; gap: 2cqw; }
.tpl-cat { font-size: 1.9cqw; font-weight: 800; letter-spacing: 0.12em; text-transform: uppercase; color: #7dd3fc; }
.tpl-headline { margin: 0; font-size: calc(6.7cqw * var(--simedia-headline-scale, 1)); font-weight: 800; line-height: 1.09; letter-spacing: -0.02em; color: #ffffff; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-family: 'Inter', sans-serif; font-size: calc(2.6cqw * var(--simedia-body-scale, 1)); line-height: 1.45; color: #dbeafe; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-handle { margin-top: 0.8cqw; font-size: 1.9cqw; font-weight: 700; color: #93c5fd; letter-spacing: 0.04em; }
CSS;

        return $this->entry('taste-cobalt-dispatch', 'Cobalt Dispatch', 'Deep cobalt broadcast card with a crisp sky-blue left rule and bold Montserrat newsroom headlines.', 'Single Image', '#12326B', '#0A1938', '#12326B', $html, $css);
    }

    /** 6. Terracotta Feature — Warm clay & cream floating editorial card for human-interest stories. */
    private function terracottaFeature(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-card" data-part="card">
    <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
    <div class="tpl-row">
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
      <span class="tpl-dot" aria-hidden="true"></span>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; box-sizing: border-box; }
.tpl-source { position: absolute; top: 3.5%; right: 5%; z-index: 20; font-size: 1.65cqw; font-weight: 600; letter-spacing: 0.05em; text-transform: uppercase; color: #faf6f0; background: rgba(67,20,7,0.65); padding: 0.8cqw 1.8cqw; border-radius: 999px; }
.tpl-card { position: absolute; left: 5%; right: 5%; bottom: 5%; z-index: 15; background: #faf6f0; color: #291811; padding: 5cqw 5.5cqw; border-radius: 2.2cqw; box-sizing: border-box; display: flex; flex-direction: column; gap: 2cqw; }
.tpl-cat { font-size: 1.9cqw; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #b5492b; }
.tpl-headline { margin: 0; font-family: 'Playfair Display', serif; font-size: calc(6.9cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.1; letter-spacing: -0.015em; color: #291811; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-size: calc(2.6cqw * var(--simedia-body-scale, 1)); line-height: 1.5; color: #573d33; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-row { margin-top: 1cqw; display: flex; align-items: center; justify-content: space-between; }
.tpl-handle { font-size: 1.95cqw; font-weight: 700; color: #b5492b; }
.tpl-dot { width: 2.2cqw; height: 2.2cqw; border-radius: 999px; background: #b5492b; }
CSS;

        return $this->entry('taste-terracotta-feature', 'Terracotta Feature', 'Warm clay and cream floating card with Playfair Display headings tailored for culture and human-interest features.', 'Carousel', '#B5492B', '#B5492B', '#FAF6F0', $html, $css);
    }

    /** 7. Brutalist Index — High-contrast Oswald condensed display type with sharp 2px black framing and ochre highlight. */
    private function brutalistIndex(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-frame">
    <div class="tpl-top">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
    </div>
    <div class="tpl-bottom" data-part="card">
      <p class="tpl-headline" data-slot="headline">{{headline}}</p>
      <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
      <div class="tpl-bar">
        <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
      </div>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Inter', sans-serif; box-sizing: border-box; padding: 3.5cqw; }
.tpl-frame { position: relative; width: 100%; height: 100%; border: 0.45cqw solid #111111; display: flex; flex-direction: column; justify-content: space-between; box-sizing: border-box; }
.tpl-top { display: flex; align-items: center; justify-content: space-between; padding: 2.6cqw 3cqw; }
.tpl-cat { background: #e5b80b; color: #111111; font-family: 'Oswald', sans-serif; font-size: 2.4cqw; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; padding: 0.7cqw 2cqw; border: 0.3cqw solid #111111; }
.tpl-source { background: #111111; color: #ffffff; font-size: 1.65cqw; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; padding: 0.8cqw 1.6cqw; }
.tpl-bottom { background: #ffffff; color: #111111; border-top: 0.45cqw solid #111111; padding: 4.2cqw 4.5cqw; display: flex; flex-direction: column; gap: 1.8cqw; }
.tpl-headline { margin: 0; font-family: 'Oswald', sans-serif; font-size: calc(7.8cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.02; text-transform: uppercase; letter-spacing: -0.01em; color: #111111; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-size: calc(2.55cqw * var(--simedia-body-scale, 1)); line-height: 1.42; color: #27272a; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-bar { padding-top: 1.6cqw; border-top: 0.25cqw solid #111111; display: flex; justify-content: flex-end; }
.tpl-handle { font-size: 1.9cqw; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; color: #111111; }
CSS;

        return $this->entry('taste-brutalist-index', 'Brutalist Index', 'Independent print zine aesthetic with Oswald condensed headlines, crisp black framing, and warm ochre tag.', 'Single Image', '#E5B80B', '#111111', '#FFFFFF', $html, $css);
    }

    /** 8. Split Dossier — Structured 58/42 split with clean matte graphite lower panel. */
    private function splitDossier(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
  <div class="tpl-panel" data-part="card">
    <div class="tpl-toprow">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
    <p class="tpl-headline" data-slot="headline">{{headline}}</p>
    <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Inter', sans-serif; box-sizing: border-box; }
.tpl-source { position: absolute; top: 3%; right: 4.5%; z-index: 20; font-size: 1.6cqw; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #f4f4f5; background: rgba(20,21,23,0.72); padding: 0.8cqw 1.8cqw; }
.tpl-panel { position: absolute; left: 0; right: 0; bottom: 0; min-height: 42%; z-index: 15; background: #141517; color: #f4f4f5; padding: 5cqw 6.5cqw 5.5cqw; border-top: 0.5cqw solid #d97706; box-sizing: border-box; display: flex; flex-direction: column; justify-content: center; gap: 2cqw; }
.tpl-toprow { display: flex; align-items: center; justify-content: space-between; gap: 2cqw; }
.tpl-cat { font-size: 1.85cqw; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #f59e0b; }
.tpl-handle { font-size: 1.85cqw; font-weight: 500; color: #a1a1aa; }
.tpl-headline { margin: 0; font-family: 'Space Grotesk', sans-serif; font-size: calc(6.6cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.09; letter-spacing: -0.025em; color: #ffffff; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-size: calc(2.55cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: #d4d4d8; overflow-wrap: break-word; text-wrap: pretty; }
[data-role="content"] .tpl-panel { min-height: 62%; }
CSS;

        return $this->entry('taste-split-dossier', 'Split Dossier', 'Balanced photo-over-graphite split layout with an amber rule and structured space for analytical copy.', 'Carousel', '#D97706', '#141517', '#141517', $html, $css);
    }

    /** 9. Botanical Calm — Deep sage framing with translucent ivory reading sheet for CSR & community stories. */
    private function botanicalCalm(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-border">
    <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
    <div class="tpl-card" data-part="card">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <p class="tpl-headline" data-slot="headline">{{headline}}</p>
      <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Poppins', 'Inter', sans-serif; box-sizing: border-box; border: 2.2cqw solid #243b31; }
.tpl-border { position: relative; width: 100%; height: 100%; box-sizing: border-box; }
.tpl-source { position: absolute; top: 3%; right: 4%; z-index: 20; font-size: 1.6cqw; font-weight: 600; letter-spacing: 0.05em; text-transform: uppercase; color: #f5f5f0; background: rgba(36,59,49,0.78); padding: 0.75cqw 1.6cqw; border-radius: 0.5cqw; }
.tpl-card { position: absolute; left: 4.5%; right: 4.5%; bottom: 4.5%; z-index: 15; background: rgba(246,247,242,0.95); color: #1b2e26; padding: 4.6cqw 5.2cqw; border-radius: 1.4cqw; box-sizing: border-box; display: flex; flex-direction: column; gap: 1.8cqw; }
.tpl-cat { font-size: 1.85cqw; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: #2f5e4b; }
.tpl-headline { margin: 0; font-size: calc(6.4cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.12; letter-spacing: -0.02em; color: #1b2e26; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; font-size: calc(2.55cqw * var(--simedia-body-scale, 1)); line-height: 1.48; color: #364e43; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-handle { margin-top: 0.6cqw; font-size: 1.85cqw; font-weight: 600; color: #2f5e4b; }
CSS;

        return $this->entry('taste-botanical-calm', 'Botanical Calm', 'Deep sage perimeter border with a soft ivory reading card designed for CSR, environment, and community reports.', 'Single Image', '#243B31', '#2F5E4B', '#F6F7F2', $html, $css);
    }

    /** 10. Obsidian Magazine — Flagship centered Playfair Display cover with thin editorial frame. */
    private function obsidianMagazine(): array
    {
        $html = <<<'HTML'
<div class="tpl-root">
  <div class="tpl-scrim" aria-hidden="true"></div>
  <div class="tpl-inner">
    <div class="tpl-head">
      <span class="tpl-cat" data-slot="category" data-hide-if-empty="true">{{category}}</span>
      <span class="tpl-source" data-slot="source" data-hide-if-empty="true">{{source}}</span>
    </div>
    <div class="tpl-center">
      <p class="tpl-headline" data-slot="headline">{{headline}}</p>
      <p class="tpl-opening" data-slot="opening" data-hide-if-empty="true">{{opening}}</p>
      <span class="tpl-handle" data-slot="handle" data-hide-if-empty="true">{{handle}}</span>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
.tpl-root { position: absolute; inset: 0; overflow: hidden; font-family: 'Inter', sans-serif; color: #fafaf9; box-sizing: border-box; padding: 4cqw; }
.tpl-scrim { position: absolute; inset: 0; background: linear-gradient(to top, rgba(12,10,9,0.94) 0%, rgba(12,10,9,0.52) 45%, rgba(12,10,9,0.18) 78%, rgba(12,10,9,0.42) 100%); }
.tpl-inner { position: relative; z-index: 15; width: 100%; height: 100%; border: 1px solid rgba(250,250,249,0.35); padding: 4.5cqw 5.5cqw; display: flex; flex-direction: column; justify-content: space-between; box-sizing: border-box; }
.tpl-head { display: flex; align-items: center; justify-content: space-between; gap: 2cqw; }
.tpl-cat { font-size: 1.85cqw; font-weight: 600; letter-spacing: 0.16em; text-transform: uppercase; color: #e7e5e4; }
.tpl-source { font-size: 1.6cqw; font-weight: 500; letter-spacing: 0.08em; text-transform: uppercase; color: rgba(231,229,228,0.75); }
.tpl-center { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 2.2cqw; }
.tpl-headline { margin: 0; font-family: 'Playfair Display', serif; font-size: calc(7.6cqw * var(--simedia-headline-scale, 1)); font-weight: 700; line-height: 1.08; letter-spacing: -0.01em; color: #ffffff; overflow-wrap: break-word; text-wrap: balance; }
.tpl-opening { margin: 0; max-width: 88%; font-size: calc(2.6cqw * var(--simedia-body-scale, 1)); line-height: 1.5; color: #d6d3d1; overflow-wrap: break-word; text-wrap: pretty; }
.tpl-handle { margin-top: 1.2cqw; padding-top: 1.8cqw; border-top: 1px solid rgba(250,250,249,0.3); font-size: 1.9cqw; font-weight: 600; letter-spacing: 0.1em; text-transform: uppercase; color: #fafaf9; }
CSS;

        return $this->entry('taste-obsidian-magazine', 'Obsidian Magazine', 'Flagship magazine cover with a fine hairline perimeter frame and centered Playfair Display editorial typography.', 'Carousel', '#FAFAF9', '#1C1917', '#0C0A09', $html, $css);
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

<?php

namespace App\Services\Templates;

class RegionalTemplateCatalog
{
    public function __construct(private TemplateHtmlSanitizer $sanitizer) {}

    /**
     * @return list<array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}>
     */
    public function all(): array
    {
        return [
            $this->tanbuSplit(),
            $this->sultengkuFramed(),
            $this->sultraCard(),
            $this->amuntaiPaper(),
            $this->pulauLautFrame(),
            $this->sumutNotebook(),
            $this->kabarEditorial(),
            $this->makassarWave(),
        ];
    }

    /**
     * Top photo split with crisp white lower panel, seam-straddling brand badge, and blue footer rule.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function tanbuSplit(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-tanbu-split',
            name: 'Tanbu Split',
            description: 'Clean photo top over a bright white headline band, seam badge, and sky-blue footer bar.',
            contentType: 'Single Image',
            accent: '#3898EC',
            tag: '#1D4ED8',
            footer: '#FFFFFF',
            fontFamily: 'plus-jakarta-sans',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => false],
            layers: [
                $this->shape('tanbu-bottom-panel', 'Bottom white panel', 'rectangle', 0, 88.5, 100, 36.5, '#FFFFFF'),
                $this->shape('tanbu-brand-badge', 'Brand badge', 'circle', 74, 78.5, 20, 20, '#FFFFFF', borderColor: '#3898EC', borderWidth: 5),
                $this->text('tanbu-logo-label', 'Logo placeholder', 'LOGO', 75, 86.2, 18, 16, 800, '#1D4ED8', textAlign: 'center', letterSpacing: 0.08),
                $this->slot('tanbu-headline', 'Headline', 'headline', 6, 94.5, 88, 40, 800, '#111111', textAlign: 'center', lineHeight: 1.22, letterSpacing: -0.01, hideIfEmpty: false),
                $this->slot('tanbu-handle', 'Account handle', 'handle', 2.5, 118.2, 54, 15, 600, '#1F2937', textAlign: 'left', lineHeight: 1.2),
                $this->shape('tanbu-blue-bar', 'Blue footer rule', 'line', 2, 121.6, 50, 0.9, '#3898EC', borderRadius: 999),
            ],
        );
    }

    /**
     * Full-bleed photo with subtle white side rails, top watermark, crimson brand mark, and floating cream card.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function sultengkuFramed(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-sultengku-framed',
            name: 'Sultengku Framed',
            description: 'Full-bleed night-friendly frame with floating warm cream headline card and crimson corner badge.',
            contentType: 'Single Image',
            accent: '#991B1B',
            tag: '#7F1D1D',
            footer: '#F7F2EA',
            fontFamily: 'oswald',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => false],
            layers: [
                $this->shape('sultengku-left-rail', 'Left white border', 'rectangle', 0, 0, 1.8, 125, '#FFFFFF'),
                $this->shape('sultengku-right-rail', 'Right white border', 'rectangle', 98.2, 0, 1.8, 125, '#FFFFFF'),
                $this->slot('sultengku-handle', 'Top watermark handle', 'handle', 4, 3.5, 52, 20, 800, '#FFFFFF', textAlign: 'left', letterSpacing: 0.03, uppercase: true, opacity: 55),
                $this->shape('sultengku-brand-box', 'Crimson brand badge', 'rectangle', 80.5, 2.5, 15.5, 15.5, '#991B1B', borderRadius: 4),
                $this->text('sultengku-logo-mark', 'Logo placeholder', 'S', 80.5, 6.2, 15.5, 44, 800, '#FFFFFF', textAlign: 'center', lineHeight: 1.0),
                $this->shape('sultengku-cream-card', 'Cream headline card', 'rectangle', 11, 85.5, 78, 26.5, '#F7F2EA', borderRadius: 4),
                $this->slot('sultengku-headline', 'Headline', 'headline', 14, 88.2, 72, 33, 800, '#1F1915', textAlign: 'center', lineHeight: 1.24, letterSpacing: 0.03, uppercase: true, hideIfEmpty: false),
            ],
        );
    }

    /**
     * Mobile sheet header with stacked card top, dark square logo tile, bordered gray headline box, and clean photo bezel.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function sultraCard(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-sultra-card',
            name: 'Sultra Card',
            description: 'App-sheet top header with dark logo tile, bordered headline box, and white gallery bezel.',
            contentType: 'Single Image',
            accent: '#F97316',
            tag: '#0A0A0A',
            footer: '#FFFFFF',
            fontFamily: 'inter',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
            layers: [
                $this->shape('sultra-top-backdrop', 'Top dark backdrop', 'rectangle', 0, 0, 100, 12, '#0F0F10'),
                $this->shape('sultra-stacked-pill', 'Stacked sheet rim', 'rectangle', 2.5, 2.6, 95, 8, '#E5E7EB', borderRadius: 28),
                $this->shape('sultra-sheet-header', 'Modal header card', 'rectangle', 0, 7.2, 100, 31.3, '#FFFFFF', borderRadius: 28),
                $this->shape('sultra-sheet-base', 'Header lower edge', 'rectangle', 0, 31, 100, 7.5, '#FFFFFF'),
                $this->shape('sultra-left-bezel', 'Left photo bezel', 'rectangle', 0, 38.5, 4.5, 86.5, '#FFFFFF'),
                $this->shape('sultra-right-bezel', 'Right photo bezel', 'rectangle', 95.5, 38.5, 4.5, 86.5, '#FFFFFF'),
                $this->shape('sultra-bottom-bezel', 'Bottom photo bezel', 'rectangle', 0, 121.5, 100, 3.5, '#FFFFFF'),
                $this->shape('sultra-close-circle', 'Close button circle', 'circle', 90, 4, 6.6, 6.6, '#D1D5DB'),
                $this->text('sultra-close-glyph', 'Close glyph', '×', 90, 4.5, 6.6, 28, 600, '#6B7280', textAlign: 'center', lineHeight: 1.0),
                $this->shape('sultra-logo-box', 'Dark logo box', 'rectangle', 2.8, 12.6, 20, 20, '#0A0A0A', borderRadius: 22),
                $this->text('sultra-logo-label', 'Logo placeholder', 'LOGO', 3.8, 19.8, 18, 18, 800, '#F97316', textAlign: 'center', letterSpacing: 0.06),
                $this->shape('sultra-headline-box', 'Headline container', 'rectangle', 25, 11.8, 71.5, 22.2, '#F3F4F6', borderColor: '#D1D5DB', borderWidth: 2, borderRadius: 22),
                $this->slot('sultra-headline', 'Headline', 'headline', 27.5, 14.8, 66.5, 26, 700, '#111111', textAlign: 'center', lineHeight: 1.28, uppercase: true, hideIfEmpty: false),
            ],
        );
    }

    /**
     * Warm paper mat border surrounding a centered photo window, top handle, bold headline, and bottom-left source credit.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function amuntaiPaper(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-amuntai-paper',
            name: 'Amuntai Paper',
            description: 'Warm paper mat frame around a centered photo with top handle, centered headline, and source footer.',
            contentType: 'Single Image',
            accent: '#6B7296',
            tag: '#1F2937',
            footer: '#ECEBE8',
            fontFamily: 'fredoka',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => true],
            layers: [
                $this->shape('amuntai-top-mat', 'Top paper mat', 'rectangle', 0, 0, 100, 17, '#ECEBE8'),
                $this->shape('amuntai-left-mat', 'Left paper mat', 'rectangle', 0, 17, 5, 76, '#ECEBE8'),
                $this->shape('amuntai-right-mat', 'Right paper mat', 'rectangle', 95, 17, 5, 76, '#ECEBE8'),
                $this->shape('amuntai-bottom-mat', 'Bottom paper mat', 'rectangle', 0, 93, 100, 32, '#ECEBE8'),
                $this->shape('amuntai-brand-badge', 'Brand badge', 'rectangle', 4.5, 3.2, 14, 10.5, '#FFFFFF', borderColor: '#D6D3CD', borderWidth: 2, borderRadius: 12),
                $this->text('amuntai-logo-label', 'Logo placeholder', 'LOGO', 4.5, 6.6, 14, 14, 800, '#1F2937', textAlign: 'center', letterSpacing: 0.06),
                $this->slot('amuntai-handle', 'Account handle', 'handle', 48, 3.5, 49, 21, 800, '#6B7296', textAlign: 'right', letterSpacing: 0.04, uppercase: true),
                $this->slot('amuntai-headline', 'Headline', 'headline', 5, 96.5, 90, 36, 800, '#111111', textAlign: 'center', lineHeight: 1.24, hideIfEmpty: false),
                $this->slot('amuntai-source', 'News source', 'source', 2.5, 119.8, 68, 16, 700, '#6B7296', textAlign: 'left', letterSpacing: 0.04, uppercase: true),
            ],
        );
    }

    /**
     * Vibrant teal outer border wrapping a rounded white top-headline card with framed middle photo and centered bottom handle.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function pulauLautFrame(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-pulau-laut-frame',
            name: 'Pulau Laut Frame',
            description: 'Teal outer frame with rounded white top-headline card, framed photo window, and centered handle.',
            contentType: 'Single Image',
            accent: '#008AA4',
            tag: '#0F172A',
            footer: '#008AA4',
            fontFamily: 'merriweather',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => false],
            layers: [
                $this->shape('pulaulaut-top-bar', 'Top teal bar', 'rectangle', 0, 0, 100, 15.5, '#008AA4'),
                $this->shape('pulaulaut-bottom-bar', 'Bottom teal bar', 'rectangle', 0, 115.5, 100, 9.5, '#008AA4'),
                $this->shape('pulaulaut-left-rail', 'Left teal frame', 'rectangle', 0, 15.5, 2.8, 100, '#008AA4'),
                $this->shape('pulaulaut-right-rail', 'Right teal frame', 'rectangle', 97.2, 15.5, 2.8, 100, '#008AA4'),
                $this->shape('pulaulaut-card-top', 'White card top', 'rectangle', 2.8, 15.5, 94.4, 33.5, '#FFFFFF', borderRadius: 32),
                $this->shape('pulaulaut-card-top-edge', 'White card header edge', 'rectangle', 2.8, 42, 94.4, 7, '#FFFFFF'),
                $this->shape('pulaulaut-card-left', 'Inner white left rail', 'rectangle', 2.8, 49, 2.4, 55, '#FFFFFF'),
                $this->shape('pulaulaut-card-right', 'Inner white right rail', 'rectangle', 94.8, 49, 2.4, 55, '#FFFFFF'),
                $this->shape('pulaulaut-card-bottom', 'White card bottom', 'rectangle', 2.8, 104, 94.4, 11.5, '#FFFFFF', borderRadius: 32),
                $this->shape('pulaulaut-card-bottom-edge', 'White card footer edge', 'rectangle', 2.8, 104, 94.4, 5, '#FFFFFF'),
                $this->shape('pulaulaut-brand-pill', 'Brand pill', 'rectangle', 5, 5.5, 26, 6.2, '#0F172A', borderColor: '#F59E0B', borderWidth: 2, borderRadius: 10),
                $this->text('pulaulaut-logo-label', 'Logo placeholder', 'NEWS BRAND', 5, 7, 26, 14, 800, '#F59E0B', textAlign: 'center', letterSpacing: 0.04),
                $this->slot('pulaulaut-headline', 'Headline', 'headline', 8, 21.5, 84, 38, 700, '#111111', textAlign: 'center', lineHeight: 1.24, hideIfEmpty: false),
                $this->slot('pulaulaut-handle', 'Account handle', 'handle', 10, 118.2, 80, 22, 800, '#0A0A0A', textAlign: 'center', letterSpacing: 0.02),
            ],
        );
    }

    /**
     * Hybrid template: tilted SVG spiral notebook page cutout in HTML/CSS + editable yellow badge & headline layers on top.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function sumutNotebook(): array
    {
        $rings = '';

        for ($i = 0; $i < 13; $i++) {
            $y = 122 + ($i * 78);
            $wireY1 = $y + 5;
            $wireY2 = $y + 13;
            $rings .= <<<SVG
      <rect x="104" y="{$y}" width="24" height="20" rx="4" fill="#2A2A2A"></rect>
      <path d="M-24 {$wireY1} C 30 {$wireY1}, 65 {$wireY1}, 116 {$wireY1}" fill="none" stroke="#1F2937" stroke-width="7" stroke-linecap="round"></path>
      <path d="M-24 {$wireY1} C 30 {$wireY1}, 65 {$wireY1}, 116 {$wireY1}" fill="none" stroke="#9CA3AF" stroke-width="2" stroke-linecap="round"></path>
      <path d="M-24 {$wireY2} C 30 {$wireY2}, 65 {$wireY2}, 116 {$wireY2}" fill="none" stroke="#111827" stroke-width="6" stroke-linecap="round"></path>
SVG;
        }

        $html = <<<HTML
<div class="tpl-notebook-root" aria-hidden="true">
  <svg class="tpl-notebook-svg" viewbox="0 0 1000 1250" preserveaspectratio="none">
    <g transform="rotate(-3 500 625)">
      <rect x="-12" y="96" width="888" height="1064" fill="#000000" opacity="0.28"></rect>
      <rect x="0" y="86" width="870" height="104" fill="#F7F7F5"></rect>
      <rect x="0" y="186" width="212" height="680" fill="#F7F7F5"></rect>
      <rect x="830" y="186" width="40" height="680" fill="#F7F7F5"></rect>
      <rect x="0" y="862" width="870" height="292" fill="#F7F7F5"></rect>
{$rings}
    </g>
  </svg>
</div>
HTML;

        $css = <<<'CSS'
.tpl-notebook-root { position: absolute; inset: 0; overflow: hidden; pointer-events: none; }
.tpl-notebook-svg { display: block; width: 100%; height: 100%; }
CSS;

        return [
            'slug' => 'simedia-regional-sumut-notebook',
            'name' => 'Sumut Notebook',
            'description' => 'Tilted spiral notebook sheet cutout over the photo with yellow corner badge and uppercase headline.',
            'content_type' => 'Single Image',
            'config' => [
                'designMode' => 'shared',
                'fontFamily' => 'montserrat',
                'frames' => ['cover' => null, 'content' => null, 'cta' => null],
                'colors' => [
                    'accent' => '#FACC15',
                    'tag' => '#111111',
                    'ink' => '#1C1C1C',
                    'footer' => '#F7F7F5',
                    'scrim' => 'linear-gradient(to top, rgba(0,0,0,0), rgba(0,0,0,0))',
                    'scrimOpacity' => 0,
                ],
                'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
                'slots' => ['category' => false, 'headline' => true, 'opening' => false, 'handle' => false, 'source' => false],
                'html' => $this->sanitizer->sanitizeHtml($html),
                'css' => $this->sanitizer->sanitizeAndScopeCss($css),
                'layers' => [
                    $this->shape('sumut-brand-badge', 'Yellow brand badge', 'rectangle', 70.5, 9.8, 15.5, 12.2, '#FACC15', borderColor: '#111111', borderWidth: 3, borderRadius: 2, rotation: -3),
                    $this->text('sumut-logo-label', 'Logo placeholder', 'LOGO', 71, 13.8, 14.5, 16, 800, '#111111', textAlign: 'center', letterSpacing: 0.06, rotation: -3),
                    $this->slot('sumut-headline', 'Headline', 'headline', 22.5, 89.2, 61, 28, 800, '#1C1C1C', textAlign: 'left', lineHeight: 1.2, uppercase: true, rotation: -3, hideIfEmpty: false),
                ],
            ],
        ];
    }

    /**
     * White top/bottom editorial split with orange headline block, circular badge, diagonal stripes, opening body, and orange base bar.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function kabarEditorial(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-kabar-editorial',
            name: 'Kabar Editorial',
            description: 'Bold orange headline block, middle photo strip, diagonal side stripes, and editorial summary copy.',
            contentType: 'Single Image',
            accent: '#F96B15',
            tag: '#F96B15',
            footer: '#F96B15',
            fontFamily: 'montserrat',
            slots: ['category' => false, 'headline' => true, 'opening' => true, 'handle' => false, 'source' => false],
            layers: [
                $this->shape('kabar-top-white', 'Top white panel', 'rectangle', 0, 0, 100, 37.5, '#FFFFFF'),
                $this->shape('kabar-bottom-white', 'Bottom white panel', 'rectangle', 0, 87.5, 100, 37.5, '#FFFFFF'),
                $this->shape('kabar-top-rule', 'Top black hairline', 'line', 0, 8, 75, 0.45, '#111111'),
                $this->shape('kabar-top-square', 'Top orange square', 'rectangle', 75, 5.2, 5.5, 5.8, '#F96B15'),
                $this->shape('kabar-headline-band', 'Orange headline block', 'rectangle', 0, 11, 75, 26.5, '#F96B15'),
                $this->slot('kabar-headline', 'Headline', 'headline', 2.2, 14.6, 70.5, 33, 800, '#FFFFFF', textAlign: 'left', lineHeight: 1.22, uppercase: true, hideIfEmpty: false),
                $this->shape('kabar-brand-circle', 'Orange brand circle', 'circle', 77.5, 13.5, 19.5, 19.5, '#F96B15'),
                $this->text('kabar-logo-label', 'Logo placeholder', 'LOGO', 78, 21.2, 18.5, 16, 800, '#FFFFFF', textAlign: 'center', letterSpacing: 0.06),
                $this->shape('kabar-left-stripes', 'Left diagonal stripes', 'stripes', 0, 87.5, 3.8, 34.5, '#FB8C47'),
                $this->slot('kabar-opening', 'Opening text', 'opening', 5.5, 91, 87.5, 22, 600, '#111111', textAlign: 'justify', lineHeight: 1.42),
                $this->shape('kabar-right-rule', 'Right vertical rule', 'line', 97, 87.5, 0.45, 34.5, '#111111'),
                $this->shape('kabar-right-square', 'Right orange square', 'rectangle', 94.5, 94.5, 5.5, 5.8, '#F96B15'),
                $this->shape('kabar-bottom-bar', 'Bottom orange bar', 'rectangle', 0, 122, 100, 3, '#F96B15'),
            ],
        );
    }

    /**
     * Top photo over a concave cyan wave bottom sheet with top-left circle badge, breaking headline, and centered handle.
     *
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function makassarWave(): array
    {
        return $this->layerEntry(
            slug: 'simedia-regional-makassar-wave',
            name: 'Makassar Wave',
            description: 'Concave cyan wave panel beneath the photo for high-impact breaking headlines and account handle.',
            contentType: 'Single Image',
            accent: '#54DCE0',
            tag: '#0F172A',
            footer: '#54DCE0',
            fontFamily: 'plus-jakarta-sans',
            slots: ['category' => false, 'headline' => true, 'opening' => false, 'handle' => true, 'source' => false],
            layers: [
                $this->shape('makassar-brand-badge', 'Cyan brand circle', 'circle', 4.5, 4, 11.5, 11.5, '#54DCE0', borderColor: '#FFFFFF', borderWidth: 2),
                $this->text('makassar-logo-label', 'Logo placeholder', 'LOGO', 4.5, 8.3, 11.5, 12, 800, '#0F172A', textAlign: 'center', letterSpacing: 0.04),
                $this->shape('makassar-wave-seam', 'Curved cyan wave', 'wave', 0, 74, 100, 9, '#54DCE0'),
                $this->shape('makassar-bottom-panel', 'Bottom cyan panel', 'rectangle', 0, 82.4, 100, 42.6, '#54DCE0'),
                $this->slot('makassar-headline', 'Headline', 'headline', 6, 84.5, 88, 38, 800, '#111827', textAlign: 'center', lineHeight: 1.22, hideIfEmpty: false),
                $this->slot('makassar-handle', 'Account handle', 'handle', 12, 116.5, 76, 24, 500, '#111827', textAlign: 'center', lineHeight: 1.2),
            ],
        );
    }

    /**
     * @param  array<string, bool>  $slots
     * @param  list<array<string, mixed>>  $layers
     * @return array{slug: string, name: string, description: string, content_type: string, config: array<string, mixed>}
     */
    private function layerEntry(
        string $slug,
        string $name,
        string $description,
        string $contentType,
        string $accent,
        string $tag,
        string $footer,
        array $slots,
        array $layers,
        ?string $fontFamily = null,
    ): array {
        return [
            'slug' => $slug,
            'name' => $name,
            'description' => $description,
            'content_type' => $contentType,
            'config' => [
                'designMode' => 'shared',
                'fontFamily' => $fontFamily,
                'frames' => ['cover' => null, 'content' => null, 'cta' => null],
                'colors' => [
                    'accent' => $accent,
                    'tag' => $tag,
                    'ink' => '#111111',
                    'footer' => $footer,
                    'scrim' => 'linear-gradient(to top, rgba(0,0,0,0), rgba(0,0,0,0))',
                    'scrimOpacity' => 0,
                ],
                'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'center', 'paddingX' => 6, 'paddingY' => 10],
                'slots' => $slots,
                'layers' => $layers,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(
        string $id,
        string $name,
        string $shapeKind,
        float $x,
        float $y,
        float $width,
        float $height,
        string $background,
        string $borderColor = 'transparent',
        int $borderWidth = 0,
        int $borderRadius = 0,
        float $rotation = 0,
        int $opacity = 100,
    ): array {
        return [
            'id' => $id,
            'type' => 'shape',
            'name' => $name,
            'visible' => true,
            'locked' => false,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $height,
            'rotation' => $rotation,
            'opacity' => $opacity,
            'shapeKind' => $shapeKind,
            'background' => $background,
            'borderColor' => $borderColor,
            'borderWidth' => $borderWidth,
            'borderRadius' => $borderRadius,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function text(
        string $id,
        string $name,
        string $text,
        float $x,
        float $y,
        float $width,
        int $fontSize,
        int $fontWeight,
        string $color,
        string $textAlign = 'left',
        float $lineHeight = 1.15,
        float $letterSpacing = 0,
        bool $uppercase = false,
        string $background = 'transparent',
        float $rotation = 0,
        int $opacity = 100,
    ): array {
        return [
            'id' => $id,
            'type' => 'text',
            'name' => $name,
            'visible' => true,
            'locked' => false,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => null,
            'rotation' => $rotation,
            'opacity' => $opacity,
            'text' => $text,
            'fontSize' => $fontSize,
            'fontWeight' => $fontWeight,
            'textAlign' => $textAlign,
            'lineHeight' => $lineHeight,
            'letterSpacing' => $letterSpacing,
            'uppercase' => $uppercase,
            'color' => $color,
            'background' => $background,
            'borderColor' => 'transparent',
            'borderWidth' => 0,
            'borderRadius' => 0,
            'paddingX' => 0,
            'paddingY' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function slot(
        string $id,
        string $name,
        string $slotKey,
        float $x,
        float $y,
        float $width,
        int $fontSize,
        int $fontWeight,
        string $color,
        string $textAlign = 'left',
        float $lineHeight = 1.2,
        float $letterSpacing = 0,
        bool $uppercase = false,
        bool $hideIfEmpty = true,
        string $background = 'transparent',
        float $rotation = 0,
        int $opacity = 100,
    ): array {
        return [
            'id' => $id,
            'type' => 'slot',
            'name' => $name,
            'visible' => true,
            'locked' => false,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => null,
            'rotation' => $rotation,
            'opacity' => $opacity,
            'slotKey' => $slotKey,
            'hideIfEmpty' => $hideIfEmpty,
            'fontSize' => $fontSize,
            'fontWeight' => $fontWeight,
            'textAlign' => $textAlign,
            'lineHeight' => $lineHeight,
            'letterSpacing' => $letterSpacing,
            'uppercase' => $uppercase,
            'color' => $color,
            'background' => $background,
            'borderColor' => 'transparent',
            'borderWidth' => 0,
            'borderRadius' => 0,
            'paddingX' => 0,
            'paddingY' => 0,
        ];
    }
}

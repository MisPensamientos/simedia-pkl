<?php

namespace App\Services\Templates;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Makes an AI or hand-written overlay safe to inject into the canvas.
 *
 * Only layout tags survive; every attribute that can execute or fetch is stripped. CSS is scoped to
 * the overlay so a template's `body`/`h1` rules can never reach the application around it.
 */
class TemplateHtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'div', 'span', 'p', 'h1', 'h2', 'h3', 'header', 'footer', 'section', 'article', 'main',
        'svg', 'g', 'path', 'rect', 'circle', 'polygon', 'line', 'polyline', 'ellipse', 'defs',
        'use', 'title', 'desc', 'lineargradient', 'radialgradient', 'stop', 'clippath',
    ];

    private const ALLOWED_ATTRIBUTES = [
        'id', 'class', 'style', 'data-hide-if-empty', 'data-part', 'data-slot', 'viewbox',
        'preserveaspectratio', 'fill', 'stroke', 'd', 'xmlns',
        'width', 'height', 'aria-hidden', 'role', 'x', 'y', 'rx', 'ry', 'cx', 'cy', 'r',
        'x1', 'y1', 'x2', 'y2', 'points', 'transform', 'stroke-width', 'stroke-linecap',
        'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity',
        'stroke-opacity', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'clip-path',
    ];

    public function sanitizeHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?><div id="simedia-template-root">'.$html.'</div>', LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('simedia-template-root');

        if (! $root instanceof DOMElement) {
            return '';
        }

        $this->cleanChildren($root);

        if ($root->childNodes->length === 1) {
            $only = $root->firstChild;

            if ($only instanceof DOMElement && strtolower($only->tagName) === 'div'
                && in_array('simedia-tpl-overlay', preg_split('/\s+/', trim($only->getAttribute('class'))) ?: [], true)) {
                $root = $only;
            }
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    public function sanitizeAndScopeCss(string $css, string $scope = '.simedia-tpl-overlay'): string
    {
        if (trim($css) === '') {
            return '';
        }

        $css = preg_replace('/\/\*[\s\S]*?\*\//', '', $css) ?? $css;
        $css = preg_replace('/@import\s+[^;]+;/i', '', $css) ?? $css;
        $css = preg_replace('/expression\s*\([^)]*\)/i', '', $css) ?? $css;
        $css = preg_replace('/url\s*\(\s*[\'"]?\s*(?:https?:)?\/\/[^)]*\)/i', 'none', $css) ?? $css;
        $css = preg_replace('/javascript\s*:/i', '', $css) ?? $css;

        return preg_replace_callback('/([^{}]+)\{/', function (array $matches) use ($scope): string {
            $selectors = trim($matches[1]);

            if ($selectors === '' || str_starts_with($selectors, '@')) {
                return $selectors.'{';
            }

            $parts = array_map(static function (string $selector) use ($scope): string {
                $selector = trim($selector);

                if ($selector === '' || str_starts_with($selector, $scope)) {
                    return $selector;
                }

                if (str_starts_with($selector, 'from') || str_starts_with($selector, 'to')
                    || preg_match('/^\d+(?:\.\d+)?%$/', $selector) === 1) {
                    return $selector;
                }

                return $scope.' '.$selector;
            }, explode(',', $selectors));

            return implode(', ', $parts).'{';
        }, $css) ?? $css;
    }

    /**
     * @return array{category: bool, headline: bool, opening: bool, handle: bool, source: bool}
     */
    public function detectSlots(string $html): array
    {
        $slots = [];

        foreach (['category', 'headline', 'opening', 'handle', 'source'] as $slot) {
            $slots[$slot] = preg_match('/\{\{\s*'.preg_quote($slot, '/').'\s*\}\}/i', $html) === 1;
        }

        return $slots;
    }

    private function cleanChildren(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->cleanChildren($child);
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = (string) $attribute->value;

                if (! in_array($name, self::ALLOWED_ATTRIBUTES, true)
                    || str_starts_with($name, 'on')
                    || preg_match('/(?:javascript|expression)\s*:/i', $value) === 1
                    || preg_match('/url\s*\(\s*[\'"]?\s*(?:https?:)?\/\//i', $value) === 1) {
                    $child->removeAttribute($attribute->name);

                    continue;
                }
            }

            $this->cleanChildren($child);
        }
    }
}

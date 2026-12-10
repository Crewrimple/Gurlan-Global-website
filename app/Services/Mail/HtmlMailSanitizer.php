<?php

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Makes untrusted HTML e-mail safe to render inside the sandboxed message frame.
 * Scripts, event handlers, forms and javascript: URLs are removed; remote images are
 * swapped for a placeholder attribute until the reader allows them.
 */
class HtmlMailSanitizer
{
    private const TRANSPARENT_PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private const FORBIDDEN_TAGS = ['script', 'iframe', 'object', 'embed', 'applet', 'form', 'input', 'button', 'select', 'textarea', 'meta', 'link', 'base', 'frame', 'frameset', 'noscript', 'svg', 'math', 'template'];

    /**
     * @param  array<string, string>  $inlineImages  content-id => data URI
     */
    public function sanitize(string $html, array $inlineImages = [], bool $allowRemoteImages = false): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8"><div id="mail-root">'.$html.'</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);

        foreach (self::FORBIDDEN_TAGS as $tag) {
            foreach (iterator_to_array($xpath->query('//'.$tag) ?: []) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        foreach (iterator_to_array($xpath->query('//*') ?: []) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                $value = trim($attribute->nodeValue ?? '');

                if (str_starts_with($name, 'on') || $name === 'srcdoc' || $name === 'formaction') {
                    $element->removeAttribute($attribute->nodeName);

                    continue;
                }

                if (in_array($name, ['href', 'src', 'background', 'xlink:href', 'poster', 'action'], true) && preg_match('/^\s*(javascript|vbscript|data:text\/html)/i', $value)) {
                    $element->removeAttribute($attribute->nodeName);

                    continue;
                }

                if ($name === 'style' && preg_match('/expression\s*\(|javascript:|behavior\s*:|@import/i', $value)) {
                    $element->removeAttribute('style');
                }
            }

            $tag = strtolower($element->tagName);

            if ($tag === 'img') {
                $this->rewriteImage($element, $inlineImages, $allowRemoteImages);
            }

            if ($tag === 'a') {
                $element->setAttribute('target', '_blank');
                $element->setAttribute('rel', 'noopener noreferrer nofollow');
            }

            if (in_array($tag, ['td', 'table', 'body', 'div'], true) && $element->hasAttribute('background')) {
                $element->removeAttribute('background');
            }
        }

        $root = $document->getElementById('mail-root');
        $output = '';

        if ($root !== null) {
            foreach ($root->childNodes as $child) {
                $output .= $document->saveHTML($child);
            }
        }

        return $output;
    }

    /**
     * @param  array<string, string>  $inlineImages
     */
    private function rewriteImage(DOMElement $image, array $inlineImages, bool $allowRemoteImages): void
    {
        $src = trim($image->getAttribute('src'));

        if (str_starts_with(strtolower($src), 'cid:')) {
            $cid = trim(substr($src, 4), '<>');
            $image->setAttribute('src', $inlineImages[$cid] ?? '');

            return;
        }

        if (preg_match('#^data:image/(png|jpe?g|gif|webp|bmp);base64,#i', $src)) {
            return;
        }

        if (preg_match('#^https?://#i', $src)) {
            if ($allowRemoteImages) {
                return;
            }

            $image->setAttribute('data-blocked-src', $src);
            $image->setAttribute('src', self::TRANSPARENT_PIXEL);

            return;
        }

        $image->removeAttribute('src');
    }

    public function textToHtml(string $text): string
    {
        $escaped = nl2br(e($text));

        return preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer nofollow">$1</a>',
            $escaped,
        ) ?? $escaped;
    }
}

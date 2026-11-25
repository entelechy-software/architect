<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list HTML sanitiser for the rich-text editor's output.
 *
 * The editor only produces a small, well-known set of tags, but nothing stops a client from sending
 * any string in its place, and that string is later rendered as HTML. Anything outside the list below
 * is removed: dangerous elements with their contents, unknown-but-harmless wrappers unwrapped to keep
 * their text, and every attribute that is not explicitly allowed (so no `on*` handlers, `style` or
 * `javascript:` URLs).
 */
final class HtmlSanitizer
{
    /** @var array<string, array<int, string>> Allowed tag => allowed attributes. */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'del' => [], 'sub' => [], 'sup' => [],
        'blockquote' => [], 'pre' => [], 'code' => ['class'],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
    ];

    /** Removed together with everything inside them. */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'template',
        'noscript', 'form', 'input', 'button', 'select', 'textarea', 'option', 'link', 'meta', 'base', 'title', 'head',
        'audio', 'video', 'source', 'track', 'canvas', 'portal', 'xmp', 'plaintext',
    ];

    private const URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        self::cleanChildren($body);

        $output = '';

        foreach ($body->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return $output;
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        // Snapshot first: the live list changes while nodes are removed or unwrapped.
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                self::cleanElement($child);

                continue;
            }

            if ($child->nodeType !== XML_TEXT_NODE) {
                $parent->removeChild($child); // comments, CDATA, processing instructions
            }
        }
    }

    private static function cleanElement(DOMElement $element): void
    {
        $tag = strtolower($element->tagName);

        if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
            $element->parentNode?->removeChild($element);

            return;
        }

        if (! array_key_exists($tag, self::ALLOWED)) {
            self::cleanChildren($element);
            self::unwrap($element);

            return;
        }

        self::cleanAttributes($element, $tag);
        self::cleanChildren($element);
    }

    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ALLOWED[$tag];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = $attribute->nodeValue ?? '';

            $keep = in_array($name, $allowed, true) && match ($name) {
                'href', 'src' => self::isSafeUrl($value, $name === 'src'),
                'target' => $value === '_blank',
                'rel' => false,
                'class' => preg_match('/^language-[\w-]+$/', $value) === 1,
                'start', 'width', 'height' => ctype_digit($value),
                default => true,
            };

            if (! $keep) {
                $element->removeAttribute($attribute->nodeName);
            }
        }

        if ($tag === 'a' && $element->hasAttribute('target')) {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function isSafeUrl(string $url, bool $isImage): bool
    {
        // Browsers ignore control characters and whitespace inside the scheme ("java\tscript:").
        $normalised = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? '';

        if ($normalised === '') {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $normalised, $match) !== 1) {
            return true; // relative or protocol-relative
        }

        $scheme = strtolower($match[1]);

        return in_array($scheme, $isImage ? ['http', 'https'] : self::URL_SCHEMES, true);
    }
}

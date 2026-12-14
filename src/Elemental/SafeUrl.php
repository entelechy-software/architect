<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

/**
 * Whether a URL given to a display component (an attachment preview, an item link) may be written into an attribute.
 *
 * Relative paths and http(s), mailto and tel URLs pass. Image data URIs pass only where the caller asks for them.
 * Everything else, notably `javascript:`, is refused; control characters are refused so a scheme cannot be hidden
 * behind whitespace.
 */
final class SafeUrl
{
    public static function allows(mixed $url, bool $imageData = false): bool
    {
        if (! is_string($url) || $url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $scheme) !== 1) {
            return true;
        }

        $scheme = strtolower($scheme[1]);

        if ($scheme === 'data') {
            return $imageData && preg_match('#^data:image/(png|jpe?g|gif|webp|avif);base64,[A-Za-z0-9+/=]+$#i', $url) === 1;
        }

        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}

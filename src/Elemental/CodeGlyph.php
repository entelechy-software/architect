<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use InvalidArgumentException;

final class CodeGlyph
{
    public static function svgDataUri(mixed $value, mixed $size, mixed $foreground, mixed $background, mixed $correction): string
    {
        if (! is_string($value) || $value === '' || ! mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('A code glyph requires non-empty UTF-8 text.');
        }
        if (! is_int($size) || $size < 160 || $size > 1024) {
            throw new InvalidArgumentException('A code glyph size must be an integer from 160 to 1024 pixels.');
        }
        if (! is_string($correction) || ! in_array($correction, ['L', 'M', 'Q', 'H'], true)) {
            throw new InvalidArgumentException('Code glyph correction must be L, M, Q or H.');
        }

        [$fg, $fgLuminance] = self::color($foreground);
        [$bg, $bgLuminance] = self::color($background);
        if ($bgLuminance <= $fgLuminance || ($bgLuminance + 0.05) / ($fgLuminance + 0.05) < 7) {
            throw new InvalidArgumentException('Code glyph colors require a light background and contrast of at least 7:1.');
        }
        $level = match ($correction) {
            'L' => ErrorCorrectionLevel::L(),
            'M' => ErrorCorrectionLevel::M(),
            'Q' => ErrorCorrectionLevel::Q(),
            'H' => ErrorCorrectionLevel::H(),
        };
        $code = Encoder::encode($value, $level, 'UTF-8');
        if ($size < 3 * ($code->getMatrix()->getWidth() + 8)) {
            throw new InvalidArgumentException('Code glyph size is too small for its content and correction level.');
        }
        $renderer = new ImageRenderer(new RendererStyle($size, 4, fill: Fill::uniformColor($bg, $fg)), new SvgImageBackEnd);
        $svg = $renderer->render($code);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** @return array{Rgb, float} */
    private static function color(mixed $value): array
    {
        if (! is_string($value) || preg_match('/^#[0-9a-f]{6}$/i', $value) !== 1) {
            throw new InvalidArgumentException('Code glyph colors must be six-digit hexadecimal values.');
        }
        $channels = array_map(static fn (int $offset): int => (int) hexdec(substr($value, $offset, 2)), [1, 3, 5]);
        $linear = array_map(static function (int $channel): float {
            $channel /= 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $channels);

        return [new Rgb(...$channels), 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2]];
    }
}

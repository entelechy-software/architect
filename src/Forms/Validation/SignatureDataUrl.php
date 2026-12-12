<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** A bounded, structurally valid PNG encoded as a canonical Base64 data URL. */
final class SignatureDataUrl implements ValidationRule
{
    private const PREFIX = 'data:image/png;base64,';

    public function __construct(
        private readonly int $maxBytes,
        private readonly int $maxWidth,
        private readonly int $maxHeight,
    ) {
        if ($maxBytes < 1 || $maxWidth < 1 || $maxHeight < 1) {
            throw new InvalidArgumentException('Signature limits must be positive.');
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_starts_with($value, self::PREFIX)) {
            $fail(__('architect::architect.forms_signature_invalid'));

            return;
        }

        $encoded = substr($value, strlen(self::PREFIX));
        $maxEncodedLength = 4 * (int) ceil($this->maxBytes / 3);
        if ($encoded === '' || strlen($encoded) > $maxEncodedLength) {
            $this->failSize($fail);

            return;
        }

        if (preg_match('/^(?:[A-Za-z0-9+\/]{4})*(?:[A-Za-z0-9+\/]{2}==|[A-Za-z0-9+\/]{3}=)?$/D', $encoded) !== 1) {
            $fail(__('architect::architect.forms_signature_invalid'));

            return;
        }

        $png = base64_decode($encoded, true);
        if ($png === false || base64_encode($png) !== $encoded) {
            $fail(__('architect::architect.forms_signature_invalid'));

            return;
        }

        if (strlen($png) > $this->maxBytes) {
            $this->failSize($fail);

            return;
        }

        if (! $this->isPng($png)) {
            $fail(__('architect::architect.forms_signature_invalid'));
        }
    }

    private function failSize(Closure $fail): void
    {
        $fail(__('architect::architect.forms_signature_too_large', ['max' => $this->maxBytes]));
    }

    private function isPng(string $png): bool
    {
        if (! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            return false;
        }

        $offset = 8;
        $length = strlen($png);
        $ihdr = null;
        $palette = false;
        $sawIdat = false;
        $endedIdat = false;
        $idat = '';
        $chunks = 0;

        while ($offset < $length) {
            $chunks++;
            if ($chunks > 512 || $offset + 12 > $length) {
                return false;
            }

            $chunkLength = $this->unsigned32(substr($png, $offset, 4));
            $type = substr($png, $offset + 4, 4);
            $dataEnd = $offset + 8 + $chunkLength;
            $chunkEnd = $dataEnd + 4;
            if ($chunkLength > $length || $dataEnd < $offset || $chunkEnd > $length) {
                return false;
            }

            $data = substr($png, $offset + 8, $chunkLength);
            if (! preg_match('/^[A-Za-z]{4}$/D', $type)
                || hash('crc32b', $type.$data, true) !== substr($png, $dataEnd, 4)) {
                return false;
            }

            if ($chunks === 1 && $type !== 'IHDR') {
                return false;
            }

            if ($type === 'IHDR') {
                if ($chunks !== 1 || $chunkLength !== 13 || $ihdr !== null) {
                    return false;
                }

                $ihdr = $this->parseHeader($data);
                if ($ihdr === null) {
                    return false;
                }
            } elseif ($type === 'PLTE') {
                if ($ihdr === null || $sawIdat || $palette || $chunkLength < 3 || $chunkLength > 768 || $chunkLength % 3 !== 0) {
                    return false;
                }
                if (in_array($ihdr['colorType'], [0, 4], true)) {
                    return false;
                }
                $palette = true;
            } elseif ($type === 'IDAT') {
                if ($ihdr === null || $endedIdat) {
                    return false;
                }
                $sawIdat = true;
                $idat .= $data;
            } elseif ($type === 'IEND') {
                if ($chunkLength !== 0 || $ihdr === null || ! $sawIdat || $idat === '' || $chunkEnd !== $length) {
                    return false;
                }
                if ($ihdr['colorType'] === 3 && ! $palette) {
                    return false;
                }

                return $this->hasValidPixelStream($idat, $ihdr);
            } elseif (ctype_upper($type[0])) {
                return false;
            }

            if ($sawIdat && $type !== 'IDAT') {
                $endedIdat = true;
            }
            $offset = $chunkEnd;
        }

        return false;
    }

    /**
     * @return array{width: int, height: int, bitDepth: int, colorType: int, interlace: int}|null
     */
    private function parseHeader(string $data): ?array
    {
        $header = unpack('Nwidth/Nheight/CbitDepth/CcolorType/Ccompression/Cfilter/Cinterlace', $data);
        if ($header === false) {
            return null;
        }

        $width = $header['width'];
        $height = $header['height'];
        $bitDepth = $header['bitDepth'];
        $colorType = $header['colorType'];
        if ($width < 1 || $height < 1 || $width > $this->maxWidth || $height > $this->maxHeight
            || $header['compression'] !== 0 || $header['filter'] !== 0 || ! in_array($header['interlace'], [0, 1], true)) {
            return null;
        }

        $depths = match ($colorType) {
            0 => [1, 2, 4, 8, 16],
            2 => [8, 16],
            3 => [1, 2, 4, 8],
            4 => [8, 16],
            6 => [8, 16],
            default => [],
        };
        if (! in_array($bitDepth, $depths, true)) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
            'bitDepth' => $bitDepth,
            'colorType' => $colorType,
            'interlace' => $header['interlace'],
        ];
    }

    /**
     * @param  array{width: int, height: int, bitDepth: int, colorType: int, interlace: int}  $header
     */
    private function hasValidPixelStream(string $compressed, array $header): bool
    {
        $channels = match ($header['colorType']) {
            0 => 1,
            2 => 3,
            3 => 1,
            4 => 2,
            6 => 4,
            default => null,
        };
        if ($channels === null) {
            return false;
        }
        $bitsPerPixel = $channels * $header['bitDepth'];
        $passes = $header['interlace'] === 0
            ? [[0, 0, 1, 1]]
            : [[0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4], [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2]];

        $expected = 0;
        $rows = [];
        foreach ($passes as [$startX, $startY, $stepX, $stepY]) {
            if ($startX >= $header['width'] || $startY >= $header['height']) {
                continue;
            }
            $width = (int) ceil(($header['width'] - $startX) / $stepX);
            $height = (int) ceil(($header['height'] - $startY) / $stepY);
            $rowBytes = (int) ceil($width * $bitsPerPixel / 8);
            for ($row = 0; $row < $height; $row++) {
                $rows[] = 1 + $rowBytes;
            }
            $expected += $height * (1 + $rowBytes);
        }

        // Malformed deflate streams warn before returning false; the false result becomes a validation error below.
        $decoded = @zlib_decode($compressed, $expected + 1);
        if ($decoded === false || strlen($decoded) !== $expected) {
            return false;
        }

        $offset = 0;
        foreach ($rows as $rowLength) {
            if (ord($decoded[$offset]) > 4) {
                return false;
            }
            $offset += $rowLength;
        }

        return $offset === strlen($decoded);
    }

    private function unsigned32(string $bytes): int
    {
        $value = unpack('Nvalue', $bytes);

        return $value === false ? 0 : $value['value'];
    }
}

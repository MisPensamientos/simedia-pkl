<?php

namespace App\Services\ImageGeneration;

use GdImage;

/**
 * Lightweight 64-bit perceptual difference hash (dHash) built on PHP GD.
 *
 * Computes two hashes per image:
 * - `full`: the entire frame (catches exact resizes, CDN crops, and JPEG re-encodes).
 * - `inner`: the top/center 80% region (catches the same photo with or without a bottom publisher
 *   banner such as a news watermark strip).
 */
final class ImageVisualHash
{
    public const DEFAULT_MAX_DISTANCE = 10;

    private const MAX_DECODE_PIXELS = 16_000_000;

    /** @var array<string, int> */
    private const NIBBLE_BITS = [
        '0' => 0, '1' => 1, '2' => 1, '3' => 2,
        '4' => 1, '5' => 2, '6' => 2, '7' => 3,
        '8' => 1, '9' => 2, 'a' => 2, 'b' => 3,
        'c' => 2, 'd' => 3, 'e' => 3, 'f' => 4,
    ];

    /**
     * @return array{full: string, inner: string}|null
     */
    public static function compute(string $bytes): ?array
    {
        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || ! isset($info[0], $info[1]) || ($info[0] * $info[1]) > self::MAX_DECODE_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 9 || $height < 8) {
            imagedestroy($image);

            return null;
        }

        $full = self::dHashRegion($image, 0, 0, $width, $height);

        // Focus on the upper/middle 80% so bottom news banners do not disguise identical photos.
        $cropX = (int) floor($width * 0.05);
        $cropW = max(9, (int) floor($width * 0.90));
        $cropH = max(8, (int) floor($height * 0.80));
        $inner = self::dHashRegion($image, $cropX, 0, $cropW, $cropH);

        imagedestroy($image);

        if ($full === null || $inner === null) {
            return null;
        }

        return [
            'full' => $full,
            'inner' => $inner,
        ];
    }

    /**
     * @param  array{full: string, inner: string}  $candidate
     * @param  list<array{full: string, inner: string}>  $existing
     */
    public static function isDuplicate(array $candidate, array $existing, int $maxDistance = self::DEFAULT_MAX_DISTANCE): bool
    {
        foreach ($existing as $other) {
            if (self::hammingDistance($candidate['full'], $other['full']) <= $maxDistance) {
                return true;
            }

            if (self::hammingDistance($candidate['inner'], $other['inner']) <= $maxDistance) {
                return true;
            }
        }

        return false;
    }

    public static function hammingDistance(string $hexA, string $hexB): int
    {
        if (strlen($hexA) !== 16 || strlen($hexB) !== 16) {
            return 64;
        }

        $distance = 0;

        for ($i = 0; $i < 16; $i++) {
            $xor = dechex(hexdec($hexA[$i]) ^ hexdec($hexB[$i]));
            $distance += self::NIBBLE_BITS[$xor] ?? 0;
        }

        return $distance;
    }

    private static function dHashRegion(GdImage $source, int $srcX, int $srcY, int $srcW, int $srcH): ?string
    {
        $small = imagecreatetruecolor(9, 8);

        if (! $small instanceof GdImage) {
            return null;
        }

        imagecopyresampled($small, $source, 0, 0, $srcX, $srcY, 9, 8, $srcW, $srcH);

        $hex = '';
        $nibble = 0;
        $bitCount = 0;

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $left = self::luminance($small, $x, $y);
                $right = self::luminance($small, $x + 1, $y);
                $nibble = ($nibble << 1) | ($left > $right ? 1 : 0);
                $bitCount++;

                if ($bitCount === 4) {
                    $hex .= dechex($nibble);
                    $nibble = 0;
                    $bitCount = 0;
                }
            }
        }

        imagedestroy($small);

        return $hex;
    }

    private static function luminance(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        return (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
    }
}

<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image;

/**
 * Decoding allocates memory for every pixel, so an image is only decoded when its pixel count is within
 * `curator.image.max_source_pixels`. The check reads stored dimensions or the file header, never the pixels.
 */
final class DecodeBudget
{
    public const int DEFAULT_MAX_SOURCE_PIXELS = 50_000_000;

    public static function maxSourcePixels(): int
    {
        return max(1, (int) (config('curator.image.max_source_pixels') ?? self::DEFAULT_MAX_SOURCE_PIXELS));
    }

    public static function allows(int $width, int $height): bool
    {
        return $width * $height <= self::maxSourcePixels();
    }

    /**
     * Whether the contents may be decoded, judged by the size their header announces. Contents whose header can't be
     * read are allowed, as no type Curator resizes lacks one.
     */
    public static function allowsContents(string $contents): bool
    {
        $size = @getimagesizefromstring($contents);

        if ($size === false) {
            return true;
        }

        return self::allows((int) $size[0], (int) $size[1]);
    }
}

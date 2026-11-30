<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors;

use Awcodes\Curator\Image\Region;
use GdImage;

/**
 * Renders a free-angle region on GD. GD's own rotation drifts by about 0.9% of the image size, tens of pixels on a
 * photo, so each output pixel is instead mapped back to the source and sampled bilinearly. Points outside the source
 * are white, as a rotation's exposed corners are on every driver.
 */
final class GdRegionResampler
{
    private const int WHITE = 0xFFFFFF;

    public static function resample(GdImage $source, Region $region): GdImage
    {
        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $width = max(1, (int) round($region->width));
        $height = max(1, (int) round($region->height));

        $output = imagecreatetruecolor($width, $height);
        imagealphablending($output, false);
        imagesavealpha($output, true);

        $radians = deg2rad($region->rotate);
        $cos = cos($radians);
        $sin = sin($radians);
        $mirror = $region->mirror ? -1.0 : 1.0;

        for ($j = 0; $j < $height; $j++) {
            $offsetY = $j + 0.5 - $height / 2;

            for ($i = 0; $i < $width; $i++) {
                $offsetX = $i + 0.5 - $width / 2;

                // Undo the rotation, then the mirror, to find the source point under this output pixel's centre.
                $sourceX = $region->centerX + $mirror * ($offsetX * $cos + $offsetY * $sin) - 0.5;
                $sourceY = $region->centerY + (-$offsetX * $sin + $offsetY * $cos) - 0.5;

                imagesetpixel($output, $i, $j, self::sample($source, $sourceWidth, $sourceHeight, $sourceX, $sourceY));
            }
        }

        return $output;
    }

    /**
     * The bilinear blend at a point given in pixel-index coordinates, where pixel (x, y) has its centre at (x, y).
     */
    private static function sample(GdImage $source, int $width, int $height, float $x, float $y): int
    {
        if ($x < -0.5 || $y < -0.5 || $x > $width - 0.5 || $y > $height - 0.5) {
            return self::WHITE;
        }

        $x = min(max($x, 0.0), $width - 1.0);
        $y = min(max($y, 0.0), $height - 1.0);

        $left = (int) floor($x);
        $top = (int) floor($y);
        $right = min($left + 1, $width - 1);
        $bottom = min($top + 1, $height - 1);

        $fractionX = $x - $left;
        $fractionY = $y - $top;

        $topLeft = imagecolorat($source, $left, $top);
        $topRight = imagecolorat($source, $right, $top);
        $bottomLeft = imagecolorat($source, $left, $bottom);
        $bottomRight = imagecolorat($source, $right, $bottom);

        $color = 0;

        foreach ([24, 16, 8, 0] as $shift) {
            $mask = $shift === 24 ? 0x7F : 0xFF;

            $upper = (($topLeft >> $shift) & $mask) * (1 - $fractionX) + (($topRight >> $shift) & $mask) * $fractionX;
            $lower = (($bottomLeft >> $shift) & $mask) * (1 - $fractionX) + (($bottomRight >> $shift) & $mask) * $fractionX;

            $color |= ((int) round($upper * (1 - $fractionY) + $lower * $fractionY)) << $shift;
        }

        return $color;
    }
}

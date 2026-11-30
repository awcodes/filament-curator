<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors;

use Awcodes\Curator\Image\Region;
use Imagick;
use ImagickPixel;

/**
 * Renders a free-angle region on Imagick in one sub-pixel distortion. Rotating the whole image and then cropping it
 * would round the crop to whole pixels, moving the result by up to half a pixel on top of the interpolation error.
 * Points outside the source are white, as a rotation's exposed corners are on every driver.
 */
final class ImagickRegionRenderer
{
    public static function render(Imagick $imagick, Region $region): void
    {
        $width = max(1, (int) round($region->width));
        $height = max(1, (int) round($region->height));

        foreach ($imagick as $frame) {
            $centerX = $region->centerX;

            if ($region->mirror) {
                $frame->flopImage();
                $centerX = $frame->getImageWidth() - $centerX;
            }

            $frame->setImageVirtualPixelMethod(Imagick::VIRTUALPIXELMETHOD_BACKGROUND);
            $frame->setImageBackgroundColor(new ImagickPixel('white'));
            $frame->setImageArtifact('distort:viewport', "{$width}x{$height}+0+0");

            // Scale-rotate-translate maps the region's centre on the source to the output's centre, rotating
            // clockwise by the region's angle.
            $frame->distortImage(Imagick::DISTORTION_SCALEROTATETRANSLATE, [
                $centerX,
                $region->centerY,
                1,
                $region->rotate,
                $width / 2,
                $height / 2,
            ], false);

            $frame->setImagePage(0, 0, 0, 0);
        }
    }
}

<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors;

use Awcodes\Curator\Image\EncodedImage;
use Awcodes\Curator\Image\Region;
use Intervention\Image\Direction;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * A decoded image being transformed. Areas outside the source, such as the corners a rotation exposes or the part of
 * a crop that reaches past an edge, are filled white.
 */
final readonly class WorkingImage
{
    private const string BACKGROUND = 'ffffff';

    public function __construct(
        private ImageInterface $image,
    ) {}

    public function width(): int
    {
        return $this->image->width();
    }

    public function height(): int
    {
        return $this->image->height();
    }

    /**
     * Crops the image to the region. The crop is placed on the canvas the rotation actually produced, since drivers
     * round a free-angle canvas differently.
     */
    public function renderRegion(Region $region): self
    {
        if (! $region->isQuarterTurn() && $this->image->driver() instanceof GdDriver) {
            foreach ($this->image->core() as $frame) {
                $frame->setNative(GdRegionResampler::resample($frame->native(), $region));
            }

            return $this;
        }

        if (! $region->isQuarterTurn() && $this->image->driver() instanceof ImagickDriver) {
            ImagickRegionRenderer::render($this->image->core()->native(), $region);

            return $this;
        }

        $sourceWidth = $this->image->width();
        $sourceHeight = $this->image->height();

        if ($region->mirror) {
            $this->image->flip(Direction::HORIZONTAL);
        }

        // GD 2.3.3, as shipped by Ubuntu and Debian, crashes PHP when an image that was already rotated, such as an
        // EXIF-oriented photo, is rotated by 0°, so a rotation that leaves the image unchanged is skipped.
        if (fmod($region->rotate, 360.0) !== 0.0) {
            $this->image->rotate($region->rotate, self::BACKGROUND);
        }

        [$offsetX, $offsetY] = $region->offsetOnRotatedCanvas($sourceWidth, $sourceHeight);

        $width = max(1, (int) round($region->width));
        $height = max(1, (int) round($region->height));

        $this->image->crop(
            $width,
            $height,
            (int) round($this->image->width() / 2 + $offsetX - $region->width / 2),
            (int) round($this->image->height() / 2 + $offsetY - $region->height / 2),
            self::BACKGROUND,
        );

        return $this;
    }

    public function resize(int $width, int $height): self
    {
        $this->image->resize($width, $height);

        return $this;
    }

    /**
     * Places the image at the offset on a white canvas of the given size.
     */
    public function pad(int $width, int $height, int $x, int $y): self
    {
        if ($this->image->width() !== $width || $this->image->height() !== $height) {
            $this->image->crop($width, $height, -$x, -$y, self::BACKGROUND);
        }

        return $this;
    }

    public function encode(string $extension, int $quality): EncodedImage
    {
        $encoded = $this->image->encodeUsingFileExtension($extension, quality: $quality);

        return new EncodedImage((string) $encoded, $encoded->mediaType());
    }
}

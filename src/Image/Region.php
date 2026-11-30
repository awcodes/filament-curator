<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image;

/**
 * A rotated rectangle measured on the upright source image: the width × height area around the centre, after the
 * source is mirrored horizontally (when mirror is set) and then rotated clockwise by `rotate` degrees about its own
 * centre. Rendering mirrors, rotates and crops in that order.
 */
final readonly class Region
{
    public function __construct(
        public float $centerX,
        public float $centerY,
        public float $width,
        public float $height,
        public float $rotate = 0.0,
        public bool $mirror = false,
    ) {}

    /**
     * The size of the canvas that holds the source once it is rotated, before any driver rounding.
     *
     * @return array{0: float, 1: float}
     */
    public static function boundingBox(int $sourceWidth, int $sourceHeight, float $rotate): array
    {
        $radians = deg2rad($rotate);
        $cos = abs(cos($radians));
        $sin = abs(sin($radians));

        return [$sourceWidth * $cos + $sourceHeight * $sin, $sourceWidth * $sin + $sourceHeight * $cos];
    }

    /**
     * The region a crop measured on the rotated canvas covers, as cropperjs v1 measures it.
     */
    public static function fromBoundingBoxCrop(
        int $sourceWidth,
        int $sourceHeight,
        float $rotate,
        bool $mirror,
        float $x,
        float $y,
        float $width,
        float $height,
    ): self {
        [$boxWidth, $boxHeight] = self::boundingBox($sourceWidth, $sourceHeight, $rotate);

        $offsetX = $x + $width / 2 - $boxWidth / 2;
        $offsetY = $y + $height / 2 - $boxHeight / 2;

        $radians = deg2rad($rotate);
        $cos = cos($radians);
        $sin = sin($radians);

        $sourceOffsetX = $cos * $offsetX + $sin * $offsetY;
        $sourceOffsetY = -$sin * $offsetX + $cos * $offsetY;

        if ($mirror) {
            $sourceOffsetX = -$sourceOffsetX;
        }

        return new self(
            centerX: $sourceWidth / 2 + $sourceOffsetX,
            centerY: $sourceHeight / 2 + $sourceOffsetY,
            width: $width,
            height: $height,
            rotate: $rotate,
            mirror: $mirror,
        );
    }

    /**
     * The region's offset from the centre of a canvas that holds the mirrored, rotated source.
     *
     * @return array{0: float, 1: float}
     */
    public function offsetOnRotatedCanvas(int $sourceWidth, int $sourceHeight): array
    {
        $offsetX = $this->centerX - $sourceWidth / 2;
        $offsetY = $this->centerY - $sourceHeight / 2;

        if ($this->mirror) {
            $offsetX = -$offsetX;
        }

        $radians = deg2rad($this->rotate);
        $cos = cos($radians);
        $sin = sin($radians);

        return [$cos * $offsetX - $sin * $offsetY, $sin * $offsetX + $cos * $offsetY];
    }

    public function isQuarterTurn(): bool
    {
        return fmod($this->rotate, 90.0) === 0.0;
    }
}

<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image;

final readonly class ImageFacts
{
    /**
     * @param  array<string, mixed>  $exif
     */
    public function __construct(
        public int $width,
        public int $height,
        public array $exif = [],
    ) {}
}

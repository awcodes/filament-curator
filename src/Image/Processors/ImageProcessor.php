<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors;

use Awcodes\Curator\Image\ImageFacts;
use Intervention\Image\Interfaces\ImageManagerInterface;

/**
 * The only code that reads or writes pixels. Uploads, placeholders, curations and Glide all go through the one image
 * manager it holds, so they always use the same driver, and every image it encodes has its metadata stripped.
 */
interface ImageProcessor
{
    public function driverName(): string;

    public function imageManager(): ImageManagerInterface;

    public function inspect(string $contents): ImageFacts;

    public function inspectFile(string $path): ImageFacts;

    public function decode(string $contents): WorkingImage;

    /**
     * A small, blurred JPEG of the image, as a data URI.
     */
    public function placeholder(string $contents): string;
}

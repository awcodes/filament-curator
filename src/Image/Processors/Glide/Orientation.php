<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors\Glide;

use Intervention\Image\Interfaces\ImageInterface;
use League\Glide\Manipulators\Orientation as GlideOrientation;

/**
 * Glide 3 turned `or=90` counter-clockwise, through intervention/image 3. Glide 4 hands the same angle to
 * intervention/image 4, which turns clockwise. Turning by the negative angle keeps every existing `or` URL rendering
 * as it did.
 */
class Orientation extends GlideOrientation
{
    public function run(ImageInterface $image): ImageInterface
    {
        $orientation = $this->getOrientation();

        if ($orientation === '90' || $orientation === '270') {
            return $image->rotate(-(float) $orientation);
        }

        return parent::run($image);
    }
}

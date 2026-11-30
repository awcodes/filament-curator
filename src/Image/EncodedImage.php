<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image;

use Stringable;

final readonly class EncodedImage implements Stringable
{
    public function __construct(
        public string $contents,
        public string $mimeType,
    ) {}

    public function __toString(): string
    {
        return $this->contents;
    }
}

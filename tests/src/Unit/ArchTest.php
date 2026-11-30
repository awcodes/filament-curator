<?php

declare(strict_types=1);

arch('only the image processors read or write pixels through intervention')
    ->expect('Awcodes\Curator')
    ->not->toUse('Intervention')
    ->ignoring('Awcodes\Curator\Image\Processors');

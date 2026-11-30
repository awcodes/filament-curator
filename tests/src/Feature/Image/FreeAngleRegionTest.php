<?php

declare(strict_types=1);

use Awcodes\Curator\Image\Processors\ImageProcessor;
use Awcodes\Curator\Image\Region;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;

// Every output pixel of a rendered region is checked against the exact inverse map back into the source. The
// gradient fixture is 32×32 with red = 8x and green = 8y at pixel centres, so 8 levels are one source pixel and the
// tolerance of 4 levels is half a source pixel. GD renders free angles with Curator's resampler, Imagick with its own
// rotation.

const FREE_ANGLE_HALF_PIXEL = 4.0;

function freeAngleUseDriver(string $driver): void
{
    if ($driver === 'imagick' && ! extension_loaded('imagick')) {
        test()->markTestSkipped('The imagick extension is not loaded.');
    }

    config()->set('curator.image.driver', $driver);
}

function freeAngleRender(string $contents, Region $region): GdImage
{
    $png = App::make(ImageProcessor::class)->decode($contents)->renderRegion($region)->encode('png', 100)->contents;

    return imagecreatefromstring($png);
}

/**
 * The source point under the centre of output pixel (i, j).
 *
 * @return array{0: float, 1: float}
 */
function freeAngleSourcePoint(Region $region, int $i, int $j): array
{
    $radians = deg2rad($region->rotate);
    $offsetX = $i + 0.5 - $region->width / 2;
    $offsetY = $j + 0.5 - $region->height / 2;

    $x = $offsetX * cos($radians) + $offsetY * sin($radians);
    $y = -$offsetX * sin($radians) + $offsetY * cos($radians);

    return [$region->centerX + ($region->mirror ? -$x : $x), $region->centerY + $y];
}

/**
 * The worst channel error over the pixels whose source point lies inside the source, at least one pixel from its
 * edges, and how many pixels whose source point lies well outside are not white.
 *
 * @return array{worst: float, checked: int, notWhite: int}
 */
function freeAngleErrors(GdImage $output, Region $region, int $size, float $levelsPerPixel): array
{
    $worst = 0.0;
    $checked = 0;
    $notWhite = 0;

    for ($i = 0; $i < imagesx($output); $i++) {
        for ($j = 0; $j < imagesy($output); $j++) {
            [$x, $y] = freeAngleSourcePoint($region, $i, $j);
            $color = imagecolorat($output, $i, $j);
            [$red, $green, $blue] = [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];

            if ($x < -1 || $y < -1 || $x > $size + 1 || $y > $size + 1) {
                $notWhite += ($red > 240 && $green > 240 && $blue > 240) ? 0 : 1;

                continue;
            }

            if ($x < 1.5 || $y < 1.5 || $x > $size - 1.5 || $y > $size - 1.5) {
                continue;
            }

            $worst = max($worst, abs($red - $levelsPerPixel * ($x - 0.5)), abs($green - $levelsPerPixel * ($y - 0.5)));
            $checked++;
        }
    }

    return ['worst' => $worst, 'checked' => $checked, 'notWhite' => $notWhite];
}

test('a free-angle region matches the inverse map within half a source pixel', function (string $driver, Region $region) {
    freeAngleUseDriver($driver);

    $output = freeAngleRender(File::get(__DIR__ . '/../../Fixtures/Files/glide/gradient.png'), $region);

    expect([imagesx($output), imagesy($output)])->toBe([(int) round($region->width), (int) round($region->height)]);

    $errors = freeAngleErrors($output, $region, 32, 8.0);

    expect($errors['checked'])->toBeGreaterThan(20)
        ->and($errors['worst'])->toBeLessThanOrEqual(FREE_ANGLE_HALF_PIXEL)
        ->and($errors['notWhite'])->toBe(0);
})->with(['gd', 'imagick'])->with([
    '30°' => [new Region(16, 16, 16, 12, 30)],
    '-17.5°' => [new Region(15, 17, 14, 14, -17.5)],
    'mirror and 30°' => [new Region(16, 15, 14, 10, 30, mirror: true)],
    '45°, reaching past the edges' => [new Region(16, 16, 30, 30, 45)],
    '-120°, off centre' => [new Region(12, 19, 12, 9, -120)],
]);

// GD's own rotation drifts in proportion to the image size, about 0.9 px at 256 px. The resampler doesn't: on a
// 256×256 gradient with one level per pixel it stays within half a pixel at every angle.
test('the gd resampler does not drift on a larger image', function (float $rotate, bool $mirror) {
    freeAngleUseDriver('gd');

    $source = imagecreatetruecolor(256, 256);

    for ($x = 0; $x < 256; $x++) {
        for ($y = 0; $y < 256; $y++) {
            imagesetpixel($source, $x, $y, ($x << 16) | ($y << 8) | 128);
        }
    }

    ob_start();
    imagepng($source);
    $contents = (string) ob_get_clean();

    $region = new Region(131.25, 120.5, 150, 110, $rotate, $mirror);

    $errors = freeAngleErrors(freeAngleRender($contents, $region), $region, 256, 1.0);

    // At one level per pixel the gradient's own rounding is half a level, so half a pixel plus that is the limit.
    expect($errors['checked'])->toBeGreaterThan(10_000)
        ->and($errors['worst'])->toBeLessThanOrEqual(1.0);
})->with([
    '30°' => [30.0, false],
    '-63.4°' => [-63.4, false],
    'mirror and 10°' => [10.0, true],
]);

test('quarter turns go through the driver rotation and are exact on both drivers', function (string $driver, float $rotate, bool $mirror) {
    freeAngleUseDriver($driver);

    $region = new Region(16, 16, 12, 20, $rotate, $mirror);

    $errors = freeAngleErrors(freeAngleRender(File::get(__DIR__ . '/../../Fixtures/Files/glide/gradient.png'), $region), $region, 32, 8.0);

    expect($errors['worst'])->toBeLessThanOrEqual(0.5);
})->with(['gd', 'imagick'])->with([
    '90°' => [90.0, false],
    '-90°' => [-90.0, false],
    '180°, mirrored' => [180.0, true],
]);

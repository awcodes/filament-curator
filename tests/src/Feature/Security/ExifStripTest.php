<?php

declare(strict_types=1);

use Awcodes\Curator\Facades\Glide;
use Awcodes\Curator\Image\Processors\ImageProcessor;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Photos carry metadata such as GPS positions. Every image Curator encodes is stripped of it, whatever the driver and
// whatever the format. The fixture is a JPEG whose EXIF block holds an ImageDescription standing in for that data.

const EXIF_STRIP_MARKER = 'CURATOR-PRIVATE-TAG';

beforeEach(function () {
    $this->storagePath = sys_get_temp_dir() . '/curator-exif-strip-' . Str::random(12);
    File::ensureDirectoryExists($this->storagePath . '/app');
    $this->app->useStoragePath($this->storagePath);

    Storage::fake('public');
    config()->set('curator.default_disk', 'public');
});

afterEach(function () {
    File::deleteDirectory($this->storagePath);
});

function exifStripTaggedJpeg(): string
{
    $image = imagecreatetruecolor(32, 24);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 50, 50));

    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    $description = EXIF_STRIP_MARKER . "\0";
    $entries = 2;
    $dataOffset = 8 + 2 + $entries * 12 + 4;

    $tiff = "II*\0" . pack('V', 8) . pack('v', $entries)
        . pack('vvVV', 0x010E, 2, strlen($description), $dataOffset)
        . pack('vvVvv', 0x0112, 3, 1, 1, 0)
        . pack('V', 0)
        . $description;

    $app1 = "Exif\0\0" . $tiff;

    return "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
}

function exifStripUseDriver(string $driver): void
{
    if ($driver === 'imagick' && ! extension_loaded('imagick')) {
        test()->markTestSkipped('The imagick extension is not loaded.');
    }

    config()->set('curator.image.driver', $driver);
}

test('the fixture carries the marker in its exif block', function () {
    $exif = exif_read_data('data://image/jpeg;base64,' . base64_encode(exifStripTaggedJpeg()));

    expect($exif['ImageDescription'])->toBe(EXIF_STRIP_MARKER);
});

test('glide output carries no metadata', function (string $driver, array $params) {
    exifStripUseDriver($driver);

    $output = Glide::getServer()->getApi()->run(exifStripTaggedJpeg(), $params);

    expect(str_contains($output, EXIF_STRIP_MARKER))->toBeFalse()
        ->and(str_contains($output, "Exif\0\0"))->toBeFalse();
})->with(['gd', 'imagick'])->with([
    'untransformed' => [[]],
    'resized' => [['w' => 16]],
    'webp' => [['fm' => 'webp']],
    'jpeg' => [['fm' => 'jpg', 'q' => 90]],
]);

test('curation output carries no metadata', function (string $driver, string $extension) {
    exifStripUseDriver($driver);

    $output = App::make(ImageProcessor::class)->decode(exifStripTaggedJpeg())->resize(16, 12)->encode($extension, 90)->contents;

    expect(str_contains($output, EXIF_STRIP_MARKER))->toBeFalse()
        ->and(str_contains($output, "Exif\0\0"))->toBeFalse();
})->with(['gd', 'imagick'])->with(['jpg', 'webp']);

test('the placeholder carries no metadata', function (string $driver) {
    exifStripUseDriver($driver);

    $placeholder = App::make(ImageProcessor::class)->placeholder(exifStripTaggedJpeg());
    $output = base64_decode(Str::after($placeholder, 'base64,'));

    expect(str_contains($output, EXIF_STRIP_MARKER))->toBeFalse()
        ->and(str_contains($output, "Exif\0\0"))->toBeFalse();
})->with(['gd', 'imagick']);

test('reading an image still reads its exif', function (string $driver) {
    exifStripUseDriver($driver);

    $facts = App::make(ImageProcessor::class)->inspect(exifStripTaggedJpeg());

    expect($facts->exif['IFD0']['ImageDescription'] ?? null)->toBe(EXIF_STRIP_MARKER);
})->with(['gd', 'imagick']);

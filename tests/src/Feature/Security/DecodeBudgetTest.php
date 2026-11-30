<?php

declare(strict_types=1);

use Awcodes\Curator\Facades\Glide;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Decoding allocates memory for every pixel, so the Glide route refuses an image over
// `curator.image.max_source_pixels` before Glide reads it. The quadrants fixture is 40×20, 800 pixels.

beforeEach(function () {
    $this->storagePath = sys_get_temp_dir() . '/curator-decode-budget-' . Str::random(12);
    File::ensureDirectoryExists($this->storagePath . '/app');
    $this->app->useStoragePath($this->storagePath);

    Storage::fake('public');

    config()->set('curator.glide_token', 'budget-token');
    config()->set('curator.default_disk', 'public');

    Storage::disk('public')->put('media/quadrants.png', File::get(__DIR__ . '/../../Fixtures/Files/glide/quadrants.png'));
});

afterEach(function () {
    File::deleteDirectory($this->storagePath);
});

function decodeBudgetMedia(array $overrides = []): void
{
    makeMedia(array_merge([
        'disk' => 'public',
        'directory' => 'media',
        'name' => 'quadrants',
        'path' => 'media/quadrants.png',
        'type' => 'image/png',
        'ext' => 'png',
        'width' => 40,
        'height' => 20,
    ], $overrides));
}

function decodeBudgetCacheFiles(): array
{
    $cache = storage_path('app/.cache');

    return File::isDirectory($cache) ? File::allFiles($cache) : [];
}

test('an image within the budget is served', function () {
    config()->set('curator.image.max_source_pixels', 800);
    decodeBudgetMedia();

    $this->get(Glide::getUrl('media/quadrants.png', ['w' => 20]))->assertOk();
});

test('an image whose stored size is over the budget is refused before glide decodes it', function () {
    config()->set('curator.image.max_source_pixels', 799);
    decodeBudgetMedia();

    $this->get(Glide::getUrl('media/quadrants.png', ['w' => 20]))->assertStatus(422);

    expect(decodeBudgetCacheFiles())->toBeEmpty();
});

test('without a stored size, the size the file header announces is checked', function (?int $width, ?int $height) {
    config()->set('curator.image.max_source_pixels', 799);
    decodeBudgetMedia(['width' => $width, 'height' => $height]);

    $this->get(Glide::getUrl('media/quadrants.png', ['w' => 20]))->assertStatus(422);

    expect(decodeBudgetCacheFiles())->toBeEmpty();
})->with([
    'no width or height' => [null, null],
    'no height' => [40, null],
]);

test('the default budget is 50 megapixels', function () {
    config()->set('curator.image.max_source_pixels', null);
    decodeBudgetMedia(['width' => 10_000, 'height' => 5_001]);

    $this->get(Glide::getUrl('media/quadrants.png', ['w' => 20]))->assertStatus(422);
});

<?php

declare(strict_types=1);

use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Resources\Media\Pages\CreateMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

test('a blank title is taken from the uploaded file name', function () {
    Livewire::test(CreateMedia::class)
        ->set('data.file', UploadedFile::fake()->image('Mountain Dusk.jpg', 20, 10))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Media::query()->sole()->title)->toBe('Mountain Dusk');
});

test('a title that is filled in is kept', function () {
    Livewire::test(CreateMedia::class)
        ->set('data.file', UploadedFile::fake()->image('Mountain Dusk.jpg', 20, 10))
        ->set('data.title', 'Evening over the ridge')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Media::query()->sole()->title)->toBe('Evening over the ridge');
});

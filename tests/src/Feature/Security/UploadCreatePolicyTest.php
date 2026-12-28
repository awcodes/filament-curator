<?php

declare(strict_types=1);

use Awcodes\Curator\Components\Modals\CuratorPanel;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Tests\Fixtures\Policies\MediaCreateAllowedPolicy;
use Awcodes\Curator\Tests\Fixtures\Policies\MediaCreateDeniedPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Uploading through the picker panel adds to the library, so it follows the media policy's `create` ability.

beforeEach(function () {
    Storage::fake('public');
});

function panelWithUpload(): Testable
{
    return Livewire::test(CuratorPanel::class, ['settings' => [
        'diskName' => 'public',
        'visibility' => 'public',
        'acceptedFileTypes' => ['image/jpeg'],
        'isMultiple' => true,
        'minSize' => 0,
        'maxSize' => 5000,
    ]])->set('panelData.files_to_add', [UploadedFile::fake()->image('photo.jpg', 200, 100)]);
}

test('a denying create policy blocks panel uploads', function (string $action) {
    Gate::policy(Media::class, MediaCreateDeniedPolicy::class);

    panelWithUpload()
        ->assertActionHidden($action)
        ->call('mountAction', $action)
        ->call('callMountedAction');

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with(['addFiles', 'addInsertFiles']);

test('files are not stored when the action check is bypassed', function () {
    Gate::policy(Media::class, MediaCreateDeniedPolicy::class);

    $created = (fn (): array => $this->createMediaFiles())->call(panelWithUpload()->instance());

    expect($created)->toBe([])
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('the panel offers no upload form when the policy denies create', function () {
    Gate::policy(Media::class, MediaCreateDeniedPolicy::class);

    Livewire::test(CuratorPanel::class)
        ->assertDontSee(trans('curator::views.panel.add_files'))
        ->assertFormFieldHidden('files_to_add');
});

test('panel uploads work when the policy allows create', function (string $action) {
    Gate::policy(Media::class, MediaCreateAllowedPolicy::class);

    panelWithUpload()
        ->assertSee(trans('curator::views.panel.add_files'))
        ->callAction($action);

    expect(Media::query()->count())->toBe(1);
})->with(['addFiles', 'addInsertFiles']);

test('panel uploads work without a policy', function (string $action) {
    panelWithUpload()->callAction($action);

    expect(Media::query()->count())->toBe(1);
})->with(['addFiles', 'addInsertFiles']);

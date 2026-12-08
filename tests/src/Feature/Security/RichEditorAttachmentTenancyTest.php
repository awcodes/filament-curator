<?php

declare(strict_types=1);

use Awcodes\Curator\Components\Forms\RichEditor\AttachCuratorMediaPlugin;
use Awcodes\Curator\Components\Forms\RichEditor\CuratorFileAttachmentProvider;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Tests\Fixtures\Livewire\RichEditorForm;
use Awcodes\Curator\Tests\Fixtures\Models\RichPost;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Workbench\App\Models\User;

/*
 * A rich editor image's data-id comes from the browser, and the attachment provider turns it into a URL wherever the
 * content is edited or rendered. Neither may reach another tenant's media: inside the panel the provider only
 * resolves the current tenant's, and the editor refuses to save another tenant's key, since content rendered outside
 * the panel has no tenant to limit it to.
 *
 * Tenancy is covered both ways an app can set it up, as in PickerScopingTest: Curator's own tenant filter, and
 * Filament's tenant scope on the Media model, stood in for by an equivalent global scope.
 */
dataset('attachment tenancy', [
    'curator tenant filter' => 'curator',
    'filament tenant scope' => 'filament',
]);

const ATTACHMENT_FILAMENT_SCOPE = 'curator-test-attachment-tenancy';

beforeEach(function () {
    Storage::fake('public');

    RichPost::$storeMediaIds = true;
    RichEditorForm::$configureEditor = null;
});

afterEach(function () {
    RichPost::$storeMediaIds = false;
    RichEditorForm::$configureEditor = null;

    Model::clearBootedModels();
});

/**
 * @return array{0: User, 1: User}
 */
function attachmentTenancy(string $mode): array
{
    config()->set('curator.features.tenancy.enabled', $mode === 'curator');
    config()->set('curator.features.tenancy.relationship_name', 'tenant');

    Filament::getCurrentOrDefaultPanel()->tenant(User::class);

    $tenant = User::factory()->create();
    $other = User::factory()->create();

    Filament::setTenant($tenant);

    if ($mode === 'filament') {
        Media::addGlobalScope(ATTACHMENT_FILAMENT_SCOPE, function (Builder $query): void {
            if (($tenant = Filament::getTenant()) instanceof Model) {
                $query->where('tenant_id', $tenant->getKey());
            }
        });
    }

    return [$tenant, $other];
}

function attachmentMedia(string $name, ?Model $tenant, array $attributes = []): Media
{
    return Media::query()->forceCreate([
        'disk' => 'public',
        'directory' => 'uploads',
        'visibility' => 'public',
        'name' => $name,
        'path' => "uploads/{$name}.jpg",
        'size' => 100,
        'type' => 'image/jpeg',
        'ext' => 'jpg',
        'tenant_id' => $tenant?->getKey(),
        ...$attributes,
    ]);
}

function attachmentImage(Media | int | string $key): string
{
    $key = $key instanceof Media ? $key->getKey() : $key;

    return "<p><img src=\"/storage/anything.jpg\" alt=\"Dusk\" data-id=\"{$key}\"></p>";
}

function attachmentRender(string $content): string
{
    return RichContentRenderer::make($content)
        ->plugins([AttachCuratorMediaPlugin::make()->storeMediaIds()])
        ->toHtml();
}

test('the provider resolves only the current tenant\'s media', function () {
    [$tenant, $other] = attachmentTenancy('curator');

    $own = attachmentMedia('own', $tenant);
    $foreign = attachmentMedia('foreign', $other);
    $provider = CuratorFileAttachmentProvider::make();

    expect($provider->getFileAttachmentUrl($own->getKey()))->toBe(Storage::disk('public')->url('uploads/own.jpg'))
        ->and($provider->getFileAttachmentUrl($foreign->getKey()))->toBeNull()
        ->and($provider->getFileAttachmentUrl((string) $foreign->getKey()))->toBeNull()
        ->and($provider->findMedia($foreign->getKey()))->toBeNull()
        ->and($provider->findTenantMedia($foreign->getKey()))->toBeNull();
});

test('content naming another tenant\'s media renders without its url', function (string $mode) {
    [, $other] = attachmentTenancy($mode);

    $foreign = attachmentMedia('foreign', $other);

    expect(attachmentRender(attachmentImage($foreign)))->not->toContain('uploads/foreign.jpg');
})->with('attachment tenancy');

test('without a current tenant saved content still renders', function () {
    [$tenant] = attachmentTenancy('curator');

    $own = attachmentMedia('own', $tenant);

    Filament::setTenant(null);

    expect(attachmentRender(attachmentImage($own)))->toContain(Storage::disk('public')->url('uploads/own.jpg'));
});

test('the provider resolves any public media when tenancy is off', function () {
    config()->set('curator.features.tenancy.enabled', false);

    $media = attachmentMedia('shared', null);

    expect(CuratorFileAttachmentProvider::make()->getFileAttachmentUrl($media->getKey()))->toBe(Storage::disk('public')->url('uploads/shared.jpg'));
});

test('the editor refuses to save another tenant\'s media', function (string $mode) {
    [, $other] = attachmentTenancy($mode);

    $foreign = attachmentMedia('foreign', $other);
    $post = RichPost::query()->create(['title' => 'Post', 'content' => '<p>Hello</p>']);

    Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->set('data.content', attachmentImage($foreign))
        ->call('save')
        ->assertHasErrors(['data.content'])
        ->assertSet('saved', null);
})->with('attachment tenancy');

test('the editor refuses a key that names no media', function () {
    attachmentTenancy('curator');

    $post = RichPost::query()->create(['title' => 'Post', 'content' => '<p>Hello</p>']);

    Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->set('data.content', attachmentImage(999))
        ->call('save')
        ->assertHasErrors(['data.content']);
});

test('the editor saves the current tenant\'s media, private media included', function (string $mode) {
    [$tenant] = attachmentTenancy($mode);

    $own = attachmentMedia('own', $tenant);
    $private = attachmentMedia('private', $tenant, ['visibility' => 'private']);
    $post = RichPost::query()->create(['title' => 'Post', 'content' => '<p>Hello</p>']);

    $component = Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->set('data.content', "<p><img src=\"/x.jpg\" data-id=\"{$own->getKey()}\"><img src=\"/y.jpg\" data-id=\"{$private->getKey()}\"></p>")
        ->call('save')
        ->assertHasNoErrors();

    expect($component->get('saved'))->toContain("data-id=\"{$own->getKey()}\"")
        ->and($component->get('saved'))->toContain("data-id=\"{$private->getKey()}\"");
})->with('attachment tenancy');

test('keys already saved on the record are kept', function () {
    [, $other] = attachmentTenancy('curator');

    $foreign = attachmentMedia('foreign', $other);
    $post = RichPost::query()->create(['title' => 'Post', 'content' => attachmentImage($foreign) . attachmentImage(999)]);

    Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->call('save')
        ->assertHasNoErrors();
});

test('the rule does not apply without a current tenant', function () {
    config()->set('curator.features.tenancy.enabled', false);

    $post = RichPost::query()->create(['title' => 'Post', 'content' => '<p>Hello</p>']);

    Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->set('data.content', attachmentImage(999))
        ->call('save')
        ->assertHasNoErrors();
});

test('the rule does not apply to an editor without curator\'s provider', function () {
    RichPost::$storeMediaIds = false;
    [, $other] = attachmentTenancy('curator');

    $foreign = attachmentMedia('foreign', $other);
    $post = RichPost::query()->create(['title' => 'Post', 'content' => '<p>Hello</p>']);

    Livewire::test(RichEditorForm::class, ['record' => $post->fresh()])
        ->set('data.content', attachmentImage($foreign))
        ->call('save')
        ->assertHasNoErrors();
});

test('an editor given the provider through its own plugin is checked too', function () {
    RichPost::$storeMediaIds = false;
    [, $other] = attachmentTenancy('curator');

    $foreign = attachmentMedia('foreign', $other);
    $provider = CuratorFileAttachmentProvider::make();

    RichEditorForm::$configureEditor = fn (RichEditor $editor): RichEditor => $editor
        ->plugins([AttachCuratorMediaPlugin::make()->storeMediaIds(provider: $provider)])
        ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => $provider->getFileAttachmentUrl($file));

    Livewire::test(RichEditorForm::class)
        ->set('data.content', attachmentImage($foreign))
        ->call('save')
        ->assertHasErrors(['data.content']);
});

test('the documented tampering check refuses another tenant\'s media', function () {
    [$tenant, $other] = attachmentTenancy('curator');

    $own = attachmentMedia('own', $tenant);
    $foreign = attachmentMedia('foreign', $other);
    $provider = CuratorFileAttachmentProvider::make();
    $allow = fn (string $file): bool => $provider->findMedia($file) !== null;

    expect($allow((string) $own->getKey()))->toBeTrue()
        ->and($allow((string) $foreign->getKey()))->toBeFalse();
});

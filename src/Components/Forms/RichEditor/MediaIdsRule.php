<?php

declare(strict_types=1);

namespace Awcodes\Curator\Components\Forms\RichEditor;

use Awcodes\Curator\Models\Media;
use Closure;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorDocumentNormalizer;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Refuses rich content whose images name media of another tenant.
 *
 * An image's `data-id` comes from the browser, and CuratorFileAttachmentProvider turns it into a URL wherever the
 * content is rendered. Inside a tenant panel the provider only resolves the current tenant's media, but outside one,
 * as on a front end, there is no tenant to limit it to. So the key has to be checked when the content is saved, while
 * the tenant of the user saving it is known.
 *
 * Every RichEditor gets the rule. It applies only while a tenant is current and the editor reads media ids through
 * Curator's provider, and it lets through files uploaded in the editor and keys already saved on the record, such as
 * media deleted since.
 */
final class MediaIdsRule
{
    public static function register(RichEditor $editor): void
    {
        $editor->rule(
            static fn (RichEditor $component): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                $provider = self::findProvider($component);

                if (! $provider instanceof CuratorFileAttachmentProvider || blank($value)) {
                    return;
                }

                $saved = array_map(strval(...), self::savedIds($component));

                foreach (self::extractIds($component, $value) as $id) {
                    if (in_array((string) $id, $saved, true)) {
                        continue;
                    }

                    if (is_string($id) && $component->getUploadedFileAttachment($id) instanceof TemporaryUploadedFile) {
                        continue;
                    }

                    if ($provider->findTenantMedia($id) instanceof Media) {
                        continue;
                    }

                    $fail(__('curator::forms.validation.media_not_permitted', ['attribute' => $component->getValidationAttribute()]));

                    return;
                }
            },
            static fn (): bool => filament()->hasTenancy() && filament()->getTenant() instanceof Model,
        );
    }

    /**
     * The Curator provider the editor reads media ids through: its rich content attribute's, or the one a Curator
     * plugin on the field supplies when the field is wired to it directly.
     */
    private static function findProvider(RichEditor $component): ?CuratorFileAttachmentProvider
    {
        $provider = $component->getFileAttachmentProvider();

        if ($provider instanceof CuratorFileAttachmentProvider) {
            return $provider;
        }

        foreach ($component->getPlugins() as $plugin) {
            if ($plugin instanceof AttachCuratorMediaPlugin && ($provider = $plugin->getFileAttachmentProvider()) instanceof CuratorFileAttachmentProvider) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * The image ids saved on the record the editor edits.
     *
     * @return array<int, mixed>
     */
    private static function savedIds(RichEditor $component): array
    {
        // getOriginalFileAttachmentPaths() is missing from older Filament 4 releases the package allows, such as 4.10.
        // @phpstan-ignore function.alreadyNarrowedType
        if (method_exists($component, 'getOriginalFileAttachmentPaths')) {
            return $component->getOriginalFileAttachmentPaths();
        }

        $record = $component->getRecord();
        $original = $record instanceof Model ? $record->getOriginal($component->getName()) : null;

        return blank($original) ? [] : self::extractIds($component, $original);
    }

    /**
     * @return array<int, int|string>
     */
    private static function extractIds(RichEditor $component, mixed $value): array
    {
        $ids = [];

        // RichEditorDocumentNormalizer is missing from the same older releases.
        $component->getTipTapEditor()
            ->setContent(class_exists(RichEditorDocumentNormalizer::class) ? app(RichEditorDocumentNormalizer::class)($value) : $value)
            ->descendants(function (object $node) use (&$ids): void {
                if ($node->type !== 'image') {
                    return;
                }

                $id = $node->attrs->id ?? null;

                if (is_int($id) || (is_string($id) && $id !== '')) {
                    $ids[] = $id;
                }
            });

        return $ids;
    }
}

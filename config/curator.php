<?php

declare(strict_types=1);

return [
    'curation_formats' => Awcodes\Curator\Enums\CurationFormats::toArray(),
    'curation_max_dimension' => 8192,
    'default_disk' => env('CURATOR_DEFAULT_DISK', env('FILESYSTEM_DISK', 'public')),
    'default_directory' => null,
    'default_visibility' => 'public',
    'features' => [
        'curations' => true,
        'file_swap' => true,
        'directory_restriction' => false,
        'preserve_file_names' => false,
        'tenancy' => [
            'enabled' => false,
            'relationship_name' => null,
        ],
    ],
    'glide_token' => env('CURATOR_GLIDE_TOKEN'),
    'image' => [
        // gd, imagick, vips or an Intervention driver class. Null falls back to the
        // driver of a server config passed to Glide::serverConfig(), then to gd.
        'driver' => env('CURATOR_IMAGE_DRIVER'),
        // Images with more pixels than this are never decoded.
        'max_source_pixels' => 50_000_000,
    ],
    'model' => Awcodes\Curator\Models\Media::class,
    'path_generator' => null,
    'resource' => [
        'label' => 'Media',
        'plural_label' => 'Media',
        'default_layout' => 'grid',
        'navigation' => [
            'group' => null,
            'icon' => 'heroicon-o-photo',
            'sort' => null,
            'should_register' => true,
            'should_show_badge' => false,
        ],
        'resource' => Awcodes\Curator\Resources\Media\MediaResource::class,
        'pages' => [
            'create' => Awcodes\Curator\Resources\Media\Pages\CreateMedia::class,
            'edit' => Awcodes\Curator\Resources\Media\Pages\EditMedia::class,
            'index' => Awcodes\Curator\Resources\Media\Pages\ListMedia::class,
        ],
        'schemas' => [
            'form' => Awcodes\Curator\Resources\Media\Schemas\MediaForm::class,
        ],
        'tables' => [
            'table' => Awcodes\Curator\Resources\Media\Tables\MediaTable::class,
        ],
    ],
    'temporary_url_expiration' => 5,
    'url_provider' => Awcodes\Curator\Providers\GlideUrlProvider::class,
];

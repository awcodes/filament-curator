<?php

declare(strict_types=1);

namespace Awcodes\Curator\Components\Forms;

use Awcodes\Curator\Concerns\CanGeneratePaths;
use Awcodes\Curator\Concerns\CanNormalizePaths;
use Awcodes\Curator\Enums\MimeType;
use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Facades\Glide;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\PathGenerators\Contracts\PathGenerator;
use Closure;
use Filament\Forms\Components\FileUpload;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToCheckFileExistence;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use ReflectionClass;
use WeakMap;

class Uploader extends FileUpload
{
    use CanGeneratePaths;
    use CanNormalizePaths;

    /**
     * Detected types and sanitized SVG markup per upload, so that validation
     * and saving read an upload once.
     *
     * @var WeakMap<TemporaryUploadedFile, string>|null
     */
    protected ?WeakMap $detectedTypes = null;

    /**
     * @var WeakMap<TemporaryUploadedFile, string>|null
     */
    protected ?WeakMap $sanitizedSvgs = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saveUploadedFileUsing(static fn (Uploader $component, TemporaryUploadedFile $file): ?array => $component->storeUploadedFile($file));

        $this->dehydrateStateUsing(fn ($component) => $component->getState());
    }

    /**
     * Store an upload on the uploader's disk, in its directory and with its visibility, and return the attributes of
     * the media record to create for it, or null when there is nothing to store.
     *
     * @return array<string, mixed>|null
     *
     * @throws ValidationException when the upload is an SVG that cannot be sanitized
     */
    public function storeUploadedFile(TemporaryUploadedFile $file): ?array
    {
        try {
            if (! $file->exists()) {
                return null;
            }
        } catch (UnableToCheckFileExistence) {
            return null;
        }

        $filename = $this->shouldPreserveFilenames()
            ? Str::of(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))->slug()
            : (string) Str::uuid();

        // Validation accepts the file on its detected type, and web servers
        // serve it by its extension, so the extension has to follow the
        // detected type rather than the name the client sent.
        $type = $this->detectFileType($file);
        $extension = MimeType::resolveExtension($type, $file->getClientOriginalExtension());

        // SVGs are served as raw markup (they are not routed through Glide),
        // so they are sanitized before anything reaches the disk, and an SVG
        // that cannot be sanitized is never stored.
        $svg = Curator::isSvg($extension) || Curator::isSvgMimeType($type)
            ? $this->sanitizedSvg($file)
            : null;

        if ($svg === '') {
            throw ValidationException::withMessages([
                $this->getStatePath() => $this->getUnsanitizableMessage(),
            ]);
        }

        if (Curator::isResizable($extension)) {
            if (Curator::isUsingCloudDisk()) {
                $content = $file->get();
            } else {
                $content = $file->getRealPath();
            }

            $manager = Glide::getServer()->getApi()->getImageManager();
            $image = $manager->read($content);
            $width = $image->width();
            $height = $image->height();
            $exif = $image->exif()->toArray();
        }

        $filename = App::make(Media::class)::uniqueName($this->getDiskName(), $this->getDirectory(), (string) $filename, $extension);

        if ($svg !== null) {
            $path = trim($this->getDirectory() . '/' . $filename . '.' . $extension, '/');

            if (! Storage::disk($this->getDiskName())->put($path, $svg, $this->getVisibility())) {
                return null;
            }

            $size = strlen($svg);
        } else {
            $storeMethod = $this->getVisibility() === 'public' ? 'storePubliclyAs' : 'storeAs';
            $size = $file->getSize();

            $path = $file->{$storeMethod}(
                $this->getDirectory(),
                $filename . '.' . $extension,
                $this->getDiskName()
            );
        }

        return [
            'disk' => $this->getDiskName(),
            'directory' => $this->getDirectory(),
            'visibility' => $this->getVisibility(),
            'name' => $filename,
            'path' => $path,
            'exif' => $exif ?? null,
            'width' => $width ?? null,
            'height' => $height ?? null,
            'size' => $size ?? null,
            'type' => $type,
            'ext' => $extension,
        ];
    }

    /**
     * @throws BindingResolutionException
     */
    public function getDirectory(): ?string
    {
        $path = $this->evaluate($this->directory) ?? config('curator.default_directory');
        $generator = $this->getPathGenerator();

        if (
            $generator &&
            class_exists($generator) &&
            (new ReflectionClass($generator))->implementsInterface(PathGenerator::class)
        ) {
            $path = App::make($generator)->getPath($path);
        }

        return $this->normalizePath($path);
    }

    /**
     * Rejects state that is not a fresh upload before Filament's own rules,
     * which expect only uploads or file paths, see it.
     */
    public function getValidationRules(): array
    {
        return [
            'bail',
            function (string $attribute, mixed $value, Closure $fail): void {
                foreach (Arr::wrap($value) as $file) {
                    if (! $file instanceof TemporaryUploadedFile) {
                        $fail(__('filament-forms::validation.tampered_file_path', ['attribute' => $this->getValidationAttribute()]));

                        return;
                    }
                }
            },
            ...parent::getValidationRules(),
            function (string $attribute, mixed $value, Closure $fail): void {
                $acceptedTypes = $this->getAcceptedFileTypes();

                foreach (Arr::wrap($value) as $file) {
                    if (! $file instanceof TemporaryUploadedFile) {
                        continue;
                    }

                    if ($acceptedTypes !== null && ! $this->isAcceptedFile($file, $acceptedTypes)) {
                        $fail($this->getValidationMessages()['mimetypes'] ?? 'validation.mimetypes')->translate([
                            'attribute' => $this->getValidationAttribute(),
                            'values' => implode(', ', $acceptedTypes),
                        ]);

                        return;
                    }

                    if (Curator::isSvgMimeType($this->detectFileType($file)) && $this->sanitizedSvg($file) === '') {
                        $fail($this->getUnsanitizableMessage());

                        return;
                    }
                }
            },
        ];
    }

    /**
     * Filament checks accepted types against the upload's getMimeType(), which
     * some Livewire 3 and 4 releases take from the type the browser declared.
     * The uploader checks the type detected from the file's bytes instead, in
     * getValidationRules().
     *
     * @param  array<string> | Arrayable | Closure  $types
     */
    public function acceptedFileTypes(array | Arrayable | Closure $types): static
    {
        $this->acceptedFileTypes = $types;

        return $this;
    }

    /**
     * The type of an upload, detected from its own bytes rather than through
     * getMimeType(), and refined where libmagic under-reports a format.
     */
    public function detectFileType(TemporaryUploadedFile $file): string
    {
        $this->detectedTypes ??= new WeakMap;

        if (! isset($this->detectedTypes[$file])) {
            $sample = MimeType::readSample($file->readStream());

            $this->detectedTypes[$file] = MimeType::refineDetectedType(
                MimeType::detectFromContents($sample),
                $file->getClientOriginalExtension(),
                fn (): string => (string) $file->get(),
                fn (): string => $sample,
            );
        }

        return $this->detectedTypes[$file];
    }

    public function saveUploadedFiles(): void
    {
        if (blank($this->getRawState())) {
            $this->rawState([]);

            return;
        }

        if (! is_array($this->getRawState())) {
            $this->rawState([$this->getRawState()]);
        }

        // The uploader never loads existing files into its state, so anything
        // other than a fresh upload came from the client and is dropped.
        $rawState = array_filter(array_map(function (mixed $file): TemporaryUploadedFile | array | null {
            if (! $file instanceof TemporaryUploadedFile) {
                return null;
            }

            $callback = $this->saveUploadedFileUsing;

            if (! $callback instanceof Closure) {
                $file->delete();

                return $file;
            }

            $storedFile = $this->evaluate($callback, [
                'file' => $file,
            ]);

            if ($storedFile === null) {
                return null;
            }

            $this->storeFileName($storedFile['path'], $file->getClientOriginalName());

            $file->delete();

            return $storedFile;
        }, Arr::wrap($this->getRawState())));

        $this->rawState($rawState);
        $this->callAfterStateUpdated();
    }

    /**
     * Matches the way Laravel's `mimetypes` rule accepts a file, including
     * refusing a PHP extension unless `php` is listed, but on the detected
     * type. The PHP list adds the `pht` and `phps` handler aliases to
     * Laravel's. It is deliberately narrower than the executable extensions
     * in MimeType, which are never kept on a stored file anyway: refusing
     * them all would reject scripts uploaded as plain text.
     *
     * @param  array<int, string>  $acceptedTypes
     */
    public function isAcceptedFile(TemporaryUploadedFile $file, array $acceptedTypes): bool
    {
        $phpExtensions = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar'];

        if (! in_array('php', $acceptedTypes, true) && in_array(mb_strtolower(trim($file->getClientOriginalExtension())), $phpExtensions, true)) {
            return false;
        }

        return MimeType::isAccepted($this->detectFileType($file), $acceptedTypes);
    }

    /**
     * The upload's markup after sanitizing, or an empty string when it cannot
     * be sanitized.
     */
    protected function sanitizedSvg(TemporaryUploadedFile $file): string
    {
        $this->sanitizedSvgs ??= new WeakMap;

        return $this->sanitizedSvgs[$file] ??= Curator::sanitizeSvg((string) $file->get());
    }

    protected function getUnsanitizableMessage(): string
    {
        return __($this->getValidationMessages()['uploaded'] ?? 'validation.uploaded', [
            'attribute' => $this->getValidationAttribute(),
        ]);
    }
}

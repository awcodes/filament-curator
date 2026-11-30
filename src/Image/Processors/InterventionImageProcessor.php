<?php

declare(strict_types=1);

namespace Awcodes\Curator\Image\Processors;

use Awcodes\Curator\Image\ImageFacts;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;

class InterventionImageProcessor implements ImageProcessor
{
    protected ImageManagerInterface $manager;

    protected string $driverName;

    /**
     * @param  string|array<string, mixed>  $driver  `gd`, `imagick`, `vips` or a driver class, or an array of
     *                                               Intervention options with the driver under `driver`, as
     *                                               Glide's `driver` setting takes it.
     */
    public function __construct(string | array $driver = 'gd')
    {
        $options = is_array($driver) ? $driver : ['driver' => $driver];
        $driver = $options['driver'] ?? 'gd';
        unset($options['driver']);

        $this->driverName = is_string($driver) ? $driver : $driver::class;

        $this->manager = ImageManager::usingDriver(match ($driver) {
            'gd' => GdDriver::class,
            'imagick' => ImagickDriver::class,
            'vips' => 'Intervention\\Image\\Drivers\\Vips\\Driver',
            default => $driver,
        }, ...[...$options, 'strip' => true]);
    }

    public function driverName(): string
    {
        return $this->driverName;
    }

    public function imageManager(): ImageManagerInterface
    {
        return $this->manager;
    }

    public function inspect(string $contents): ImageFacts
    {
        return $this->facts($this->manager->decodeBinary($contents));
    }

    public function inspectFile(string $path): ImageFacts
    {
        return $this->facts($this->manager->decodePath($path));
    }

    public function decode(string $contents): WorkingImage
    {
        return new WorkingImage($this->manager->decodeBinary($contents));
    }

    public function placeholder(string $contents): string
    {
        $placeholder = $this->manager->decodeBinary($contents)
            ->scaleDown(400)
            ->blur(10)
            ->encodeUsingFileExtension('jpg', quality: 30);

        return 'data:image/jpeg;base64,' . base64_encode((string) $placeholder);
    }

    protected function facts(ImageInterface $image): ImageFacts
    {
        return new ImageFacts($image->width(), $image->height(), $image->exif()->toArray());
    }
}

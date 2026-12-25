<?php

namespace Formwork\Services\Providers;

use Formwork\Cms\App;
use Formwork\Files\FileFactory;
use Formwork\Files\FileUriGenerator;
use Formwork\Files\Services\FileUploader;
use Formwork\Images\ImageFactory;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;

/**
 * @since 3.0.0
 */
final class FilesServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(FileFactory::class)
            ->parameter('associations.image/jpeg', [ImageFactory::class, 'make'])
            ->parameter('associations.image/png', [ImageFactory::class, 'make'])
            ->parameter('associations.image/gif', [ImageFactory::class, 'make'])
            ->parameter('associations.image/webp', [ImageFactory::class, 'make'])
            ->parameter('associations.image/avif', [ImageFactory::class, 'make'])
            ->parameter('associations.image/svg+xml', [ImageFactory::class, 'make']);

        $container->define(ImageFactory::class);

        $container->define(FileUriGenerator::class);

        $container->define(FileUploader::class);
    }

    public function boot(App $app): void {}
}

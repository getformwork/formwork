<?php

namespace Formwork\Images;

use Formwork\Config\Config;

/**
 * Creates images from their path
 */
final readonly class ImageFactory
{
    public function __construct(
        private Config $config,
    ) {}

    /**
     * Create a new Image instance
     *
     * @param array<string, mixed> $options
     * @param array<string, mixed> $data    Metadata of the image
     */
    public function make(string $path, array $options = [], array $data = []): Image
    {
        /**
         * @var array<string, mixed>
         */
        $defaults = $this->config->getArray('system.images', []);

        return new Image($path, [...$defaults, ...$options], $data);
    }
}

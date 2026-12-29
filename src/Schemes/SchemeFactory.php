<?php

namespace Formwork\Schemes;

use Formwork\Services\Container;

/**
 * Creates schemes from their data
 */
final readonly class SchemeFactory
{
    public function __construct(
        private Container $container,
    ) {}

    /**
     * Create a new Scheme instance
     *
     * @param array<string, mixed> $data
     */
    public function make(string $id, array $data = []): Scheme
    {
        return $this->container->build(Scheme::class, ['id' => $id, 'data' => $data]);
    }
}

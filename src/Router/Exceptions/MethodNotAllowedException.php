<?php

namespace Formwork\Router\Exceptions;

/**
 * Thrown when the routes matching the request do not accept its method
 *
 * @since 3.0.0
 */
final class MethodNotAllowedException extends RouteNotFoundException
{
    /**
     * @param non-empty-list<string> $allowedMethods
     */
    public function __construct(
        string $message,
        private readonly array $allowedMethods,
    ) {
        parent::__construct($message);
    }

    /**
     * Get the methods accepted by the routes
     *
     * @return non-empty-list<string>
     */
    public function allowedMethods(): array
    {
        return $this->allowedMethods;
    }
}

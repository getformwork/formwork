<?php

namespace Formwork\Http;

use Formwork\Data\Contracts\ArraySerializable;

/**
 * Interface for responses
 */
interface ResponseInterface extends ArraySerializable
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $content, ResponseStatus $responseStatus = ResponseStatus::OK, array $headers = []);

    /**
     * @param array{content: string, status: ResponseStatus, headers: array<string, string>} $properties
     */
    public static function __set_state(array $properties): static;

    /**
     * Get the response content
     */
    public function content(): string;

    /**
     * Get the HTTP status
     */
    public function status(): ResponseStatus;

    /**
     * Get the HTTP headers
     */
    public function headers(): ResponseHeaders;

    /**
     * Prepare the response according to the given HTTP request
     */
    public function prepare(Request $request): static;

    /**
     * Send the HTTP status
     */
    public function sendStatus(): void;

    /**
     * Send the HTTP status and headers
     */
    public function sendHeaders(): void;

    /**
     * Send the HTTP status and headers and output the content
     */
    public function send(): void;
}

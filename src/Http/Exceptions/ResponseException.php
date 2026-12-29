<?php

namespace Formwork\Http\Exceptions;

use Formwork\Http\Response;
use RuntimeException;

/**
 * Thrown to stop the rendering of a page and send a response in its place, e.g. a redirect
 *
 * @since 3.0.0
 */
class ResponseException extends RuntimeException
{
    public function __construct(
        private readonly Response $response,
    ) {
        parent::__construct('The rendering has been replaced by a response');
    }

    /**
     * Get the response to send
     */
    public function response(): Response
    {
        return $this->response;
    }
}

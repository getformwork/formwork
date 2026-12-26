<?php

namespace Formwork\Controllers;

use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Throwable;

/**
 * Interface for the controller of the error responses
 */
interface ErrorsControllerInterface
{
    /**
     * Create an error response
     */
    public function error(ResponseStatus $responseStatus = ResponseStatus::InternalServerError, ?Throwable $throwable = null): Response;
}

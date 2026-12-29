<?php

namespace Formwork\Events;

use Formwork\Http\Request;
use Throwable;

/**
 * Dispatched when an exception is thrown, with the exception and the request
 *
 * @since 2.3.0
 */
class ExceptionThrownEvent extends Event
{
    public function __construct(Throwable $throwable, Request $request)
    {
        parent::__construct('exceptionThrown', ['throwable' => $throwable, 'request' => $request]);
    }

    /**
     * Get the thrown exception
     */
    public function throwable(): Throwable
    {
        return $this->data['throwable'];
    }

    /**
     * Get the request
     */
    public function request(): Request
    {
        return $this->data['request'];
    }
}

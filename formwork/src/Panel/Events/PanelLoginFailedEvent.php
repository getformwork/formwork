<?php

namespace Formwork\Panel\Events;

use Formwork\Events\Event;
use Formwork\Http\Request;

/**
 * @since 2.5.0
 */
class PanelLoginFailedEvent extends Event
{
    public function __construct(string $login, Request $request)
    {
        parent::__construct('panelLoginFailed', ['login' => $login, 'request' => $request]);
    }

    /**
     * Get the username or email used to log in
     */
    public function login(): string
    {
        return $this->data['login'];
    }

    /**
     * Get the request
     */
    public function request(): Request
    {
        return $this->data['request'];
    }
}

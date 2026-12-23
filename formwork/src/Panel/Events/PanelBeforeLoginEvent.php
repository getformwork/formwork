<?php

namespace Formwork\Panel\Events;

use Formwork\Events\Event;
use Formwork\Http\Request;
use Formwork\Users\User;

/**
 * Dispatched when the credentials of a user are verified, before logging them in
 *
 * @since 2.5.0
 */
class PanelBeforeLoginEvent extends Event
{
    public function __construct(User $user, Request $request)
    {
        parent::__construct('panelBeforeLogin', ['user' => $user, 'request' => $request, 'steps' => []]);
    }

    /**
     * Get the user who is logging in
     */
    public function user(): User
    {
        return $this->data['user'];
    }

    /**
     * Get the request
     */
    public function request(): Request
    {
        return $this->data['request'];
    }

    /**
     * Get the names of the routes of the steps, in the order they were added
     *
     * @return list<string>
     */
    public function steps(): array
    {
        return $this->data['steps'];
    }

    /**
     * Add a step to complete before the user is logged in
     *
     * The route must be a panel route. It can be visited only while the step is the current one,
     * and completes the step with `PendingLogin::completeStep()`, then redirects to the login.
     */
    public function addStep(string $route): void
    {
        if (!in_array($route, $this->data['steps'], true)) {
            $this->data['steps'][] = $route;
        }
    }
}

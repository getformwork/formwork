<?php

namespace Formwork\Panel;

use Formwork\Http\Session\Session;
use Formwork\Users\User;
use Formwork\Users\Users;
use LogicException;

/**
 * Login whose credentials are verified, waiting for the steps added by the `panelBeforeLogin` listeners
 *
 * Each step is the name of a panel route, which can be visited until the step is completed.
 *
 * @since 2.5.0
 */
final class PendingLogin
{
    /**
     * Session key of the pending login
     */
    public const string SESSION_PENDING_LOGIN_KEY = '_formwork_pending_login';

    /**
     * @param int $duration Seconds available to complete the steps
     */
    public function __construct(
        private Session $session,
        private Users $users,
        private int $duration,
    ) {}

    /**
     * Start a pending login of the given user
     *
     * @param non-empty-list<string> $steps Names of the routes of the steps, in order
     */
    public function start(User $user, array $steps): void
    {
        $this->session->regenerate();
        $this->session->set(self::SESSION_PENDING_LOGIN_KEY, ['username' => $user->username(), 'steps' => $steps, 'expires' => time() + $this->duration]);
    }

    /**
     * Get the user of the pending login, if any and not expired
     */
    public function user(): ?User
    {
        if (($data = $this->data()) === null) {
            return null;
        }

        $user = $this->users->get($data['username']);

        return $user instanceof User ? $user : null;
    }

    /**
     * Get the route name of the current step, if any
     */
    public function step(): ?string
    {
        return $this->data()['steps'][0] ?? null;
    }

    /**
     * Mark the given step as completed, if it is the current one
     */
    public function completeStep(string $step): void
    {
        $data = $this->data();

        if ($data === null || $data['steps'][0] !== $step) {
            return;
        }

        array_shift($data['steps']);
        $this->session->set(self::SESSION_PENDING_LOGIN_KEY, $data);
    }

    /**
     * End the pending login once all steps are completed, returning its user to be logged in
     *
     * @throws LogicException If there is no pending login or some steps are not completed
     */
    public function complete(): User
    {
        if (($user = $this->user()) === null) {
            throw new LogicException('Cannot complete a login without a pending login');
        }

        if ($this->step() !== null) {
            throw new LogicException('Cannot complete a login with steps to complete');
        }

        $this->cancel();

        return $user;
    }

    /**
     * Cancel the pending login
     */
    public function cancel(): void
    {
        $this->session->remove(self::SESSION_PENDING_LOGIN_KEY);
    }

    /**
     * @return array{username: string, steps: list<string>, expires: int}|null
     */
    private function data(): ?array
    {
        if (!$this->session->isStarted() && !$this->session->hasPrevious()) {
            return null;
        }

        /** @var ?array{username: string, steps: list<string>, expires: int} */
        $data = $this->session->get(self::SESSION_PENDING_LOGIN_KEY);

        if ($data === null) {
            return null;
        }

        if ($data['expires'] < time()) {
            $this->cancel();
            return null;
        }

        return $data;
    }
}

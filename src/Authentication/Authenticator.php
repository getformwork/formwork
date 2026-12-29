<?php

namespace Formwork\Authentication;

use Formwork\Authentication\Exceptions\AuthenticationFailedException;
use Formwork\Authentication\Exceptions\RateLimitExceededException;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Http\Session\Session;
use Formwork\Users\User;
use Formwork\Users\Users;
use SensitiveParameter;
use Throwable;

/**
 * Logs users in and out
 *
 * @since 2.3.0
 */
class Authenticator
{
    public function __construct(
        protected readonly Users $users,
        protected readonly Session $session,
        protected readonly RateLimiter $rateLimiter,
    ) {}

    /**
     * Log in a user with the given credentials
     *
     * @throws AuthenticationFailedException If authentication fails
     * @throws RateLimitExceededException    If rate limit is exceeded
     */
    public function login(
        string $login,
        #[SensitiveParameter]
        string $password,
    ): User {
        $user = $this->verifyCredentials($login, $password);

        $this->completeLogin($user);

        return $user;
    }

    /**
     * Return the user matching the given credentials, without logging them in
     *
     * @throws AuthenticationFailedException If authentication fails
     * @throws RateLimitExceededException    If rate limit is exceeded
     *
     * @since 2.5.0
     */
    public function verifyCredentials(
        string $login,
        #[SensitiveParameter]
        string $password,
    ): User {
        try {
            $this->rateLimiter->assertAllowed();

            $user = $this->users->find($login) ?? $this->users->findByEmail($login);

            if (!$user?->verifyPassword($password)) {
                throw new AuthenticationFailedException(sprintf('Authentication failed for "%s"', $login));
            }
        } catch (RateLimitExceededException|AuthenticationFailedException $e) {
            // Delay processing for 0.5-1s
            usleep(random_int(500, 1000) * 1000);

            throw $e;
        } catch (Throwable $e) {
            // Wrap any unexpected throwable into an AuthenticationFailedException
            throw new AuthenticationFailedException(sprintf('Authentication failed for "%s"', $login), $e->getCode(), previous: $e);
        }

        $this->rateLimiter->resetAttempts();

        return $user;
    }

    /**
     * Log in a user whose credentials have already been verified
     *
     * @since 2.5.0
     */
    public function completeLogin(User $user): void
    {
        $this->session->regenerate();
        $this->session->set(Users::SESSION_LOGGED_USER_KEY, $user->username());

        $user->set('lastAccess', time());
        $this->users->save($user);
    }

    /**
     * Log out the currently logged in user
     *
     * @throws UserNotLoggedException If no user is logged in
     */
    public function logout(): void
    {
        if ($this->users->current() === null) {
            throw new UserNotLoggedException('Cannot logout, no user is logged in');
        }
        $this->session->regenerate();
        $this->session->remove(Users::SESSION_LOGGED_USER_KEY);
    }
}

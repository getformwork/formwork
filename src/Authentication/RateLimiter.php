<?php

namespace Formwork\Authentication;

use Formwork\Authentication\Exceptions\RateLimitExceededException;
use Formwork\Data\Registry;
use Formwork\Http\Request;

/**
 * Limits the login attempts of a visitor in a period of time
 *
 * @since 2.3.0
 */
final class RateLimiter
{
    /**
     * Hash which identifies the visitor making the access attempts
     */
    private readonly string $attemptHash;

    /**
     * The number of access attempts
     */
    private int $attempts = 0;

    /**
     * Time of last valid attempt
     */
    private int $lastAttemptTime;

    public function __construct(
        private readonly Registry $registry,
        private readonly int $limit,
        private readonly int $resetTime,
        private readonly string $rootPath,
        Request $request,
    ) {
        // Hash visitor IP address followed by the installation root path.
        // Do NOT use any client-controlled values as formerly done with
        // `$request->host()`, as this could be used to bypass the rate limit
        $this->attemptHash = hash('sha256', "{$request->ip()}@" . $this->rootPath);

        if ($registry->has($this->attemptHash)) {
            [$this->attempts, $this->lastAttemptTime] = $registry->get($this->attemptHash);
        }
    }

    /**
     * Assert that access attempts are allowed
     *
     * @throws RateLimitExceededException If attempts limit is reached
     */
    public function assertAllowed(): void
    {
        $this->registerAttempt();
        if ($this->hasReachedLimit()) {
            throw new RateLimitExceededException('Rate limit exceeded', $this->resetTime);
        }
    }

    /**
     * Check if the attempts limit is reached
     */
    public function hasReachedLimit(): bool
    {
        return $this->attempts > $this->limit;
    }

    /**
     * Register an access attempt
     */
    public function registerAttempt(): void
    {
        if (isset($this->lastAttemptTime) && time() - $this->lastAttemptTime > $this->resetTime) {
            $this->resetAttempts();
        }
        if ($this->hasReachedLimit()) {
            // Do not register further attempts if limit is reached
            return;
        }
        $this->registry->set($this->attemptHash, [++$this->attempts, time()]);
    }

    /**
     * Reset the registry of the attempts
     */
    public function resetAttempts(): void
    {
        $this->attempts = 0;
        $this->registry->remove($this->attemptHash);
    }

    /**
     * Get the attempts reset time
     */
    public function getResetTime(): int
    {
        return $this->resetTime;
    }
}

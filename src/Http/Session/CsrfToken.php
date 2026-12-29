<?php

namespace Formwork\Http\Session;

use Formwork\Http\Request;

/**
 * Generates and validates the CSRF tokens that protect forms
 */
final readonly class CsrfToken
{
    /**
     * Session key to store the CSRF token
     */
    private const string SESSION_KEY_PREFIX = '_formwork_csrf_tokens';

    public function __construct(
        private Request $request,
    ) {}

    /**
     * Generate a new CSRF token
     */
    public function generate(string $name): string
    {
        $token = base64_encode(random_bytes(36));
        $this->request->session()->set(self::SESSION_KEY_PREFIX . ".{$name}", $token);
        return $token;
    }

    /**
     * Check if a CSRF token exists
     */
    public function has(string $name): bool
    {
        return $this->request->session()->has(self::SESSION_KEY_PREFIX . ".{$name}");
    }

    /**
     * Get a CSRF token by name
     *
     * @param bool $autoGenerate Whether to generate the token if it does not exist
     */
    public function get(string $name, bool $autoGenerate = false): ?string
    {
        if ($autoGenerate && !$this->has($name)) {
            return $this->generate($name);
        }
        return $this->request->session()->get(self::SESSION_KEY_PREFIX . ".{$name}");
    }

    /**
     * Check if the given CSRF token is valid
     */
    public function validate(string $name, string $token): bool
    {
        return ($storedToken = $this->get($name)) && hash_equals($token, $storedToken);
    }

    /**
     * Remove a CSRF token from the session data
     */
    public function destroy(string $name): void
    {
        $this->request->session()->remove(self::SESSION_KEY_PREFIX . ".{$name}");
    }
}

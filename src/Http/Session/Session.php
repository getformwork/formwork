<?php

namespace Formwork\Http\Session;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataMultipleGetter;
use Formwork\Data\Traits\DataMultipleSetter;
use Formwork\Http\Request;
use Formwork\Http\Session\Handler\FileSessionHandler;
use Formwork\Http\Utils\Cookie;
use Formwork\Http\Utils\Header;
use InvalidArgumentException;
use RuntimeException;

/**
 * Stores and retrieves data that persists across requests
 */
class Session implements Arrayable
{
    use DataArrayable;
    use DataMultipleGetter {
        has as protected baseHas;
        get as protected baseGet;
    }
    use DataMultipleSetter {
        set as protected baseSet;
        remove as protected baseRemove;
    }

    /**
     * Session name used for cookies
     */
    protected const string SESSION_NAME = 'formwork_session';

    /**
     * Key used to store messages in session data
     */
    protected const string SESSION_MESSAGES_KEY = '_formwork_messages';

    /**
     * Regex pattern for session IDs
     */
    protected const string SESSION_ID_REGEX = '/^[a-z0-9,-]{22,256}$/i';

    /**
     * Session messages
     */
    protected ?Messages $messages = null;

    /**
     * Session name
     */
    protected string $name = self::SESSION_NAME;

    /**
     * Whether the session has been started
     */
    protected bool $started = false;

    /**
     * Session duration in seconds
     */
    protected int $duration = 0;

    /**
     * Session save path
     */
    protected string $path;

    /**
     * Handler which stores the session files
     */
    protected ?FileSessionHandler $handler = null;

    /**
     * @throws RuntimeException If the `session` extension is not loaded or sessions are disabled
     */
    public function __construct(
        protected readonly Request $request,
    ) {
        if (!extension_loaded('session')) {
            throw new RuntimeException(sprintf('Class %s requires the extension "session" to be enabled', static::class));
        }

        if (session_status() === PHP_SESSION_DISABLED) {
            throw new RuntimeException('Sessions disabled by PHP configuration');
        }
    }

    /**
     * Check if the request has the ID of an existing session, without starting
     * a session for visitors who have none or whose session is missing or expired
     *
     * @since 2.4.0
     */
    public function hasPrevious(): bool
    {
        $id = $this->request->cookies()->get($this->name, '');

        if (!preg_match(self::SESSION_ID_REGEX, $id)) {
            return false;
        }

        if ($this->started) {
            return session_id() === $id;
        }

        return $this->handler()->validateId($id, readOnly: true);
    }

    /**
     * Start the session
     *
     * @throws RuntimeException If a session is already started or its ID cannot be determined
     */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Session already started');
        }

        session_name($this->name);

        if (!session_id()) {
            $id = $this->request->cookies()->get($this->name, '');

            if (!preg_match(self::SESSION_ID_REGEX, $id)) {
                $id = '';
            }

            session_id($id);
        }

        session_set_save_handler($this->handler());

        session_start([
            'cache_limiter'   => '',
            'cache_expire'    => 0,
            'use_strict_mode' => true,
        ]);

        Header::send('Cache-Control', 'no-store, no-cache, must-revalidate');

        if (($id = session_id()) === false) {
            throw new RuntimeException('Cannot get session id');
        }

        Cookie::send($this->name, $id, $this->getCookieOptions());

        $this->data = &$_SESSION;

        // The previous messages are not in the data of the new session
        $this->messages = null;

        $this->started = true;
    }

    /**
     * Save the session data
     */
    public function save(): void
    {
        if (!$this->started) {
            return;
        }

        session_write_close();

        $this->started = false;
    }

    /**
     * Destroy the session
     */
    public function destroy(): void
    {
        session_destroy();

        Cookie::remove($this->name, $this->getCookieOptions());

        $this->started = false;
    }

    /**
     * Regenerate the session ID
     *
     * @param bool $preserveData Whether to keep the data of the session
     *
     * @throws RuntimeException If the session ID cannot be created
     */
    public function regenerate(bool $preserveData = true): void
    {
        $data = [];
        $moveData = static function (array &$source, array &$destination): void {
            foreach ($source as $key => $value) {
                $destination[$key] = $value;
                unset($source[$key]);
            }
        };
        if (session_status() === PHP_SESSION_ACTIVE) {
            if ($preserveData) {
                $moveData($_SESSION, $data);
            }
            session_destroy();
        }
        $newId = session_create_id();
        if ($newId === false) {
            throw new RuntimeException('Cannot create new session id');
        }
        session_id($newId);
        $this->start();

        if ($preserveData) {
            $moveData($data, $_SESSION);
        }
    }

    /**
     * Check if the session has been started
     */
    public function isStarted(): bool
    {
        return $this->started;
    }

    /**
     * Get the session name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Set the session name
     *
     * @throws RuntimeException If the session is already started
     */
    public function setName(string $name): void
    {
        if ($this->started) {
            throw new RuntimeException('Cannot set session name: session already started');
        }

        $this->name = $name;
    }

    /**
     * Set the session duration
     *
     * @throws RuntimeException If the session is started but its ID cannot be determined
     */
    public function setDuration(int $duration): void
    {
        $this->duration = $duration;
        $this->handler = null;

        if ($this->started) {
            if (($id = session_id()) === false) {
                throw new RuntimeException('Cannot get session id');
            }
            Cookie::send($this->name, $id, $this->getCookieOptions());
        }
    }

    /**
     * Set the session files path
     *
     * @throws RuntimeException If the session is already started
     *
     * @since 2.3.0
     */
    public function setPath(string $path): void
    {
        if ($this->started) {
            throw new RuntimeException('Cannot set session save path: session already started');
        }

        $this->path = $path;
        $this->handler = null;
    }

    /**
     * Get the session messages
     */
    public function messages(): Messages
    {
        if (!$this->started) {
            $this->start();
        }

        if ($this->messages !== null) {
            return $this->messages;
        }

        $this->data[self::SESSION_MESSAGES_KEY] ??= [];

        return $this->messages = new Messages($this->data[self::SESSION_MESSAGES_KEY]);
    }

    /**
     * Check if the session has the given key
     */
    public function has(string $key): bool
    {
        if (!$this->started) {
            $this->start();
        }

        if (str_starts_with($key, self::SESSION_MESSAGES_KEY)) {
            throw new InvalidArgumentException(sprintf('The key "%s" is reserved', self::SESSION_MESSAGES_KEY));
        }

        return $this->baseHas($key);
    }

    /**
     * Get the session value for the given key
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->started) {
            $this->start();
        }

        if (str_starts_with($key, self::SESSION_MESSAGES_KEY)) {
            throw new InvalidArgumentException(sprintf('The key "%s" is reserved', self::SESSION_MESSAGES_KEY));
        }

        return $this->baseGet($key, $default);
    }

    /**
     * Remove the session value for the given key
     */
    public function remove(string $key): void
    {
        if (!$this->started) {
            $this->start();
        }

        if (str_starts_with($key, self::SESSION_MESSAGES_KEY)) {
            throw new InvalidArgumentException(sprintf('The key "%s" is reserved', self::SESSION_MESSAGES_KEY));
        }

        $this->baseRemove($key);
    }

    /**
     * Set the session value for the given key
     */
    public function set(string $key, mixed $value): void
    {
        if (!$this->started) {
            $this->start();
        }

        if (str_starts_with($key, self::SESSION_MESSAGES_KEY)) {
            throw new InvalidArgumentException(sprintf('The key "%s" is reserved', self::SESSION_MESSAGES_KEY));
        }

        $this->baseSet($key, $value);
    }

    /**
     * Get the handler which stores the session files
     */
    protected function handler(): FileSessionHandler
    {
        return $this->handler ??= new FileSessionHandler($this->path ?? null, $this->duration);
    }

    /**
     * Get the session cookie options
     *
     * @return array{expires: int, path: string, secure: bool, httpOnly: bool, sameSite: Cookie::SAMESITE_LAX|Cookie::SAMESITE_NONE|Cookie::SAMESITE_STRICT}
     */
    protected function getCookieOptions(): array
    {
        $options = [
            'expires'  => 0,
            'path'     => $this->request->root(),
            'secure'   => $this->request->isSecure(),
            'httpOnly' => true,
            'sameSite' => Cookie::SAMESITE_STRICT,
        ];

        if ($this->duration > 0) {
            $options['expires'] = time() + $this->duration;
        }

        return $options;
    }
}

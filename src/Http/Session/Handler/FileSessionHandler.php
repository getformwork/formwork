<?php

namespace Formwork\Http\Session\Handler;

use Formwork\Utils\Exceptions\FileSystemException;
use Formwork\Utils\FileSystem;
use RuntimeException;
use SessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Stores the session data in files and deletes the expired ones
 *
 * @since 2.3.0
 */
class FileSessionHandler implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    /**
     * Session files path
     */
    protected readonly string $path;

    /**
     * Session files prefix
     */
    protected string $prefix = 'sess_';

    /**
     * Session duration in seconds (0 means no server-side expiration)
     */
    protected readonly int $duration;

    /**
     * Open file handles
     *
     * @var array<string, resource>
     */
    protected array $handles = [];

    /**
     * @param string|null $path     Session files path. If `null`, the default path will be used (as per "session.save_path" ini setting or system temp directory)
     * @param int         $duration Session duration in seconds since last activity. If 0, sessions are never considered expired on read
     */
    public function __construct(?string $path = null, int $duration = 0)
    {
        $this->duration = max(0, $duration);
        $this->path = FileSystem::normalizePath($path ?? $this->getDefaultPath());
    }

    /**
     * Initialize the session
     */
    public function open(string $savePath, string $name): bool
    {
        try {
            if (!FileSystem::isDirectory($this->path, false)) {
                FileSystem::createDirectory($this->path, recursive: true);
            }
        } catch (FileSystemException) {
            return false;
        }

        return true;
    }

    /**
     * Close the session
     */
    public function close(): bool
    {
        $success = true;

        foreach ($this->handles as $handle) {
            if (@flock($handle, LOCK_UN) === false) {
                $success = false;
            }

            @fclose($handle);
        }

        $this->handles = [];

        return $success;
    }

    /**
     * Read the session data
     */
    public function read(string $sessionId): string|false
    {
        $file = $this->filePath($sessionId);

        if ($this->isExpired($file)) {
            $this->destroy($sessionId);
        }

        $handle = $this->handles[$sessionId] ?? null;

        // Reuse a previously opened handle only if it's still a valid resource.
        if ($handle === null || !is_resource($handle)) {
            unset($this->handles[$sessionId]);
            $handle = $this->getHandle($file);
        }

        if ($handle === false) {
            return '';
        }

        clearstatcache(filename: $file);
        rewind($handle);

        $data = (string) stream_get_contents($handle);

        $this->handles[$sessionId] = $handle;

        return $data;
    }

    /**
     * Write the session data
     */
    public function write(string $sessionId, string $data): bool
    {
        $file = $this->filePath($sessionId);

        $handle = $this->handles[$sessionId] ?? $this->getHandle($file);

        if ($handle === false) {
            return false;
        }

        unset($this->handles[$sessionId]);

        $result = $this->writeToHandle($handle, $data);

        if ($result) {
            @chmod($file, 0o600 & ~umask());
        }

        return $result;
    }

    /**
     * Destroy a session
     */
    public function destroy(string $sessionId): bool
    {
        $file = $this->filePath($sessionId);

        if (isset($this->handles[$sessionId])) {
            if (is_resource($this->handles[$sessionId])) {
                @flock($this->handles[$sessionId], LOCK_UN);
                @fclose($this->handles[$sessionId]);
            }
            unset($this->handles[$sessionId]);
        }

        if (!FileSystem::isFile($file, false)) {
            return true;
        }

        try {
            FileSystem::deleteFile($file);
            return true;
        } catch (FileSystemException) {
            return false;
        }
    }

    /**
     * Delete the expired sessions
     *
     * @return false|int Number of deleted sessions
     */
    public function gc(int $maxLifetime): int|false
    {
        $now = time();
        $deleted = 0;

        if (!FileSystem::isDirectory($this->path, false)) {
            return 0;
        }

        foreach (FileSystem::listFiles($this->path, true) as $item) {
            if (!str_starts_with($item, $this->prefix)) {
                continue;
            }

            $file = FileSystem::joinPaths($this->path, $item);

            if (!FileSystem::isFile($file, false)) {
                continue;
            }

            try {
                if (FileSystem::lastModifiedTime($file) + $maxLifetime < $now) {
                    FileSystem::deleteFile($file);
                    $deleted++;
                }
            } catch (FileSystemException) {
                // The file may have been removed or changed by another process
                continue;
            }
        }

        return $deleted;
    }

    /**
     * Create a new session ID
     *
     * @throws RuntimeException If the session ID cannot be created
     */
    public function create_sid(): string
    {
        return session_create_id() ?: throw new RuntimeException('Cannot create session ID');
    }

    /**
     * Validate a session ID
     *
     * @param bool $readOnly Whether to leave an expired session file in place instead of deleting it
     */
    public function validateId(string $sessionId, bool $readOnly = false): bool
    {
        $file = $this->filePath($sessionId);

        if ($this->isExpired($file)) {
            if (!$readOnly) {
                $this->destroy($sessionId);
            }

            return false;
        }

        return FileSystem::isFile($file, false);
    }

    /**
     * Update the session timestamp
     */
    public function updateTimestamp(string $sessionId, string $data): bool
    {
        $file = $this->filePath($sessionId);

        if (FileSystem::isFile($file, false)) {
            try {
                return FileSystem::touch($file);
            } catch (FileSystemException) {
                return false;
            }
        }

        // If file does not exist, create it with provided data
        return $this->write($sessionId, $data);
    }

    /**
     * Check if a session file exists and its last activity is older than the duration
     */
    protected function isExpired(string $file): bool
    {
        if ($this->duration === 0 || !FileSystem::isFile($file, false)) {
            return false;
        }

        try {
            return FileSystem::lastModifiedTime($file) + $this->duration < time();
        } catch (FileSystemException) {
            return false;
        }
    }

    /**
     * Get a file handle with an exclusive lock
     *
     * @return false|resource
     */
    protected function getHandle(string $file)
    {
        if (($handle = @fopen($file, 'c+b')) === false) {
            return false;
        }

        if (flock($handle, LOCK_EX) === false) {
            fclose($handle);
            return false;
        }

        return $handle;
    }

    /**
     * Write data using an open handle, then release the lock and close it
     *
     * @param resource $handle
     */
    protected function writeToHandle($handle, string $data): bool
    {
        if (!is_resource($handle)) {
            return false;
        }

        if (ftruncate($handle, 0) === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return false;
        }

        rewind($handle);

        $written = fwrite($handle, $data);

        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $written !== false && $written === strlen($data);
    }

    /**
     * Get the default session path from `php.ini` or the system temporary directory
     */
    protected function getDefaultPath(): string
    {
        $path = ini_get('session.save_path') ?: sys_get_temp_dir();

        // session.save_path can be in the form "N;/path", use the part after the last semicolon
        if (($pos = strrpos($path, ';')) !== false) {
            return substr($path, $pos + 1);
        }

        return $path;
    }

    /**
     * Get the file path for a given session ID
     */
    protected function filePath(string $sessionId): string
    {
        // Sanitize session ID to prevent directory traversal
        $sessionId = basename($sessionId);
        return FileSystem::joinPaths($this->path, "{$this->prefix}{$sessionId}");
    }
}

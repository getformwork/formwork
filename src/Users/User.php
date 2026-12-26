<?php

namespace Formwork\Users;

use Formwork\Config\Config;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Files\FileFactory;
use Formwork\Images\Image;
use Formwork\Schemes\Scheme;
use Formwork\Users\Exceptions\UserImageNotFoundException;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * Represents a user with their profile, role and permissions
 */
class User extends Model
{
    public const int MINIMUM_USERNAME_LENGTH = 3;

    public const int MAXIMUM_USERNAME_LENGTH = 20;

    public const string USERNAME_REGEX = '/^[a-zA-Z][a-zA-Z0-9]*([\-._][a-zA-Z0-9]+)*$/';

    public const int MINIMUM_PASSWORD_LENGTH = 8;

    protected const string MODEL_IDENTIFIER = 'user';

    protected const array DEFAULTS = [
        'username'    => null,
        'fullname'    => null,
        'hash'        => null,
        'email'       => null,
        'language'    => 'en',
        'role'        => 'user',
        'image'       => null,
        'colorScheme' => 'auto',
        'lastAccess'  => null,
    ];

    /**
     * User image
     */
    protected ?Image $image = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        protected Config $config,
        protected FileFactory $fileFactory,
        protected RoleCollection $roleCollection,
    ) {
        $this->data = Arr::undot($data);
    }

    public function __debugInfo(): array
    {
        $data = $this->data;
        // Unset hash to avoid exposure
        unset($data['hash']);
        return $data;
    }

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme ??= $this->app()->schemes()->get('users.user');
    }

    /**
     * Save the user
     *
     * @see Users::save()
     */
    public function save(): void
    {
        $this->app()->site()->users()->save($this);
    }

    /**
     * Delete the user with their image
     *
     * @see Users::delete()
     */
    public function delete(): void
    {
        $this->app()->site()->users()->delete($this);
    }

    /**
     * Get the user image
     *
     * @throws UserImageNotFoundException If the user image file is not a valid image
     */
    #[Getter]
    public function image(): ?Image
    {
        if ($this->image !== null) {
            return $this->image;
        }

        $path = FileSystem::joinPaths($this->config->getString('system.users.paths.images'), (string) $this->rawValue('image'));

        if (!FileSystem::isFile($path, assertExists: false)) {
            return $this->image = null;
        }

        $file = $this->fileFactory->make($path);

        if (!($file instanceof Image)) {
            throw new UserImageNotFoundException('Invalid user image');
        }

        return $this->image = $file;
    }

    /**
     * Get the user role
     */
    public function role(): Role
    {
        $role = $this->rawValue('role');

        if ($role === null) {
            throw new LogicException(sprintf('User "%s" has no role assigned', $this->username()));
        }

        if (!$this->roleCollection->has($role)) {
            throw new LogicException(sprintf('User "%s" has an invalid role assigned: "%s"', $this->username(), $role));
        }

        /** @var Role */
        return $this->roleCollection->get($role);
    }

    /**
     * Get the user color scheme
     */
    public function colorScheme(): ColorScheme
    {
        return ColorScheme::from($this->rawValue('colorScheme'));
    }

    /**
     * Get the user permissions
     */
    public function permissions(): Permissions
    {
        return $this->role()->permissions();
    }

    /**
     * Check if the given password authenticates the user
     */
    public function verifyPassword(
        #[SensitiveParameter]
        string $password,
    ): bool {
        return Password::verify($password, $this->getPasswordHash());
    }

    /**
     * Check if the user has the `admin` role
     */
    public function isAdmin(): bool
    {
        return $this->role()->id() === 'admin';
    }

    #[Getter(export: false)]
    protected function hash(): never
    {
        throw new LogicException('Cannot access user password hash');
    }

    /**
     * Set the user username
     *
     * @throws LogicException if the username is already set
     */
    #[Setter]
    protected function setUsername(string $username): void
    {
        if ($this->username() !== null) {
            throw new LogicException('Cannot change username of an existing user');
        }

        $length = strlen($username);

        if ($length < self::MINIMUM_USERNAME_LENGTH || $length > self::MAXIMUM_USERNAME_LENGTH) {
            throw new InvalidValueException(sprintf('Username must be between %d and %d characters long', self::MINIMUM_USERNAME_LENGTH, self::MAXIMUM_USERNAME_LENGTH));
        }

        if (!Constraint::matchesRegex($username, self::USERNAME_REGEX)) {
            throw new InvalidValueException(sprintf('Invalid username "%s"', $username));
        }

        $this->data['username'] = $username;
    }

    /**
     * Get the user password hash
     */
    protected function getPasswordHash(): string
    {
        return Arr::get($this->data, 'hash')
            ?? throw new UnexpectedValueException(sprintf('User "%s" has no password hash set', $this->username()));
    }

    /**
     * Set the user password hash
     *
     * @throws InvalidValueException If the password is too short
     */
    #[Setter('password')]
    protected function setPasswordHash(
        #[SensitiveParameter]
        string $password,
    ): void {
        if (strlen($password) < self::MINIMUM_PASSWORD_LENGTH) {
            throw new InvalidValueException(sprintf('Password must be at least %d characters long', self::MINIMUM_PASSWORD_LENGTH));
        }

        try {
            $hash = Password::hash($password);
        } catch (InvalidArgumentException $e) {
            throw new InvalidValueException($e->getMessage(), 'invalidFields');
        }

        Arr::set($this->data, 'hash', $hash);
    }

    /**
     * Set the user email, which is checked not to be used by another user when saving
     *
     * @throws InvalidValueException If the e-mail address is not valid
     */
    #[Setter]
    protected function setEmail(string $email): void
    {
        if (!Constraint::isEmail($email)) {
            throw new InvalidValueException(sprintf('Invalid e-mail address "%s"', $email));
        }

        $this->data['email'] = $email;
    }

    /**
     * Set the user role
     *
     * @throws InvalidValueException if the role does not exist
     */
    #[Setter]
    protected function setRole(string $role): void
    {
        if (!$this->roleCollection->has($role)) {
            throw new InvalidValueException(sprintf('Role "%s" does not exist', $role));
        }

        $this->data['role'] = $role;
    }

    /**
     * Set the user image. The file of the previous one is deleted when saving
     */
    #[Setter]
    protected function setImage(string|Image|null $image): void
    {
        if ($image instanceof Image) {
            $imagesPath = FileSystem::joinPaths($this->config->getString('system.users.paths.images'));

            if (!Path::isRelativeTo($image->path(), $imagesPath)) {
                throw new LogicException('User image must be located in the user images directory');
            }

            $image = $image->name();
        }

        Arr::set($this->data, 'image', $image);

        // The image is loaded again when needed
        $this->image = null;
    }
}

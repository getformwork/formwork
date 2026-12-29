<?php

namespace Formwork\Users;

use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Files\FileFactory;
use Formwork\Images\Image;
use Formwork\Schemes\Scheme;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Exceptions\EmailAlreadyUsedException;
use Formwork\Users\Exceptions\UsernameAlreadyUsedException;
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

    /**
     * User image
     */
    protected ?Image $image = null;

    /**
     * @param array<string, mixed> $data    Data of a new user. The password is replaced by its hash
     * @param array<string, mixed> $account Data read from the account of an existing user
     *
     * @throws InvalidValueException If the username, the password, the e-mail address or the role is not valid
     */
    public function __construct(array $data = [], array $account = [])
    {
        $this->data = Arr::undot($account);

        $this->setMultiple($data);
    }

    public function __debugInfo(): array
    {
        return $this->data();
    }

    public static function defaults(): array
    {
        return [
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
    }

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme ??= $this->app()->schemes()->get('users.user');
    }

    /**
     * Save the user
     *
     * @throws EmailAlreadyUsedException    If the e-mail address is already used by another user
     * @throws LogicException               If the user has no username
     * @throws UsernameAlreadyUsedException If the username is already used by another user
     * @throws ValidationException          If a modified value, or any value if the user is new, is not valid
     *
     * @see Users::save()
     */
    public function save(): void
    {
        $this->app()->getService(Users::class)->save($this);
    }

    /**
     * Delete the user with their image
     *
     * @throws LogicException      If the user has no username
     * @throws TranslatedException If an event listener prevents the deletion
     *
     * @see Users::delete()
     */
    public function delete(): void
    {
        $this->app()->getService(Users::class)->delete($this);
    }

    /**
     * Get the user image
     *
     * @throws UnexpectedValueException If the user image file is not a valid image
     */
    #[Getter]
    public function image(): ?Image
    {
        if ($this->image !== null) {
            return $this->image;
        }

        $path = FileSystem::joinPaths($this->app()->config()->getString('system.users.paths.images'), (string) $this->rawValue('image'));

        if (!FileSystem::isFile($path, assertExists: false)) {
            return $this->image = null;
        }

        $file = $this->app()->getService(FileFactory::class)->make($path);

        if (!($file instanceof Image)) {
            throw new UnexpectedValueException('Invalid user image');
        }

        return $this->image = $file;
    }

    /**
     * Delete the user image and save the user
     *
     * @throws ValidationException If a modified value is not valid
     *
     * @see Users::deleteImage()
     */
    public function deleteImage(): void
    {
        $this->app()->getService(Users::class)->deleteImage($this);
    }

    /**
     * Get the user role, or `null` if it is not among the ones of the site, e.g. because it has been deleted
     */
    public function role(): ?Role
    {
        return $this->app()->getService(RoleCollection::class)->get((string) $this->rawValue('role'));
    }

    /**
     * Get the user color scheme
     */
    public function colorScheme(): ColorScheme
    {
        return ColorScheme::tryFrom((string) $this->rawValue('colorScheme')) ?? ColorScheme::Auto;
    }

    /**
     * Get the user permissions. No permission is granted without a role
     */
    public function permissions(): Permissions
    {
        return $this->role()?->permissions() ?? new Permissions([]);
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
     * Check if the user is the logged in one
     */
    public function isLoggedIn(): bool
    {
        return $this->app()->getService(Users::class)->current() === $this;
    }

    /**
     * Check if the user has the `admin` role
     */
    public function isAdmin(): bool
    {
        return $this->role()?->id() === 'admin';
    }

    /**
     * Get the user data, except the password hash
     */
    #[Getter(export: false)]
    public function data(): array
    {
        return array_diff_key($this->data, ['hash' => null]);
    }

    #[Getter(export: false)]
    protected function hash(): never
    {
        throw new LogicException('Cannot access user password hash');
    }

    /**
     * Set the user username
     *
     * @throws LogicException        If the username is already set
     * @throws InvalidValueException If the username is not valid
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
     *
     * @throws UnexpectedValueException If the user has no password hash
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
            throw new InvalidValueException($e->getMessage(), 'invalidFields', previous: $e);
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
     * @throws InvalidValueException If the role does not exist
     */
    #[Setter]
    protected function setRole(string $role): void
    {
        if (!$this->app()->getService(RoleCollection::class)->has($role)) {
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
            $imagesPath = FileSystem::joinPaths($this->app()->config()->getString('system.users.paths.images'));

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

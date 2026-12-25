<?php

namespace Formwork\Users;

use Formwork\Authentication\Authenticator;
use Formwork\Authentication\Exceptions\AuthenticationFailedException;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Config\Config;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Files\FileFactory;
use Formwork\Http\Request;
use Formwork\Images\Image;
use Formwork\Parsers\Yaml;
use Formwork\Schemes\Scheme;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Events\UserAfterDeleteEvent;
use Formwork\Users\Events\UserAfterSaveEvent;
use Formwork\Users\Events\UserBeforeDeleteEvent;
use Formwork\Users\Events\UserBeforeSaveEvent;
use Formwork\Users\Exceptions\UserImageNotFoundException;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use UnexpectedValueException;

class User extends Model
{
    public const int MINIMUM_USERNAME_LENGTH = 3;

    public const int MAXIMUM_USERNAME_LENGTH = 20;

    public const string USERNAME_REGEX = '/^[a-zA-Z][a-zA-Z0-9]*([\-._][a-zA-Z0-9]+)*$/';

    public const int MINIMUM_PASSWORD_LENGTH = 8;

    protected const string MODEL_IDENTIFIER = 'user';

    /**
     * Default data of the user
     *
     * @var array<string, mixed>
     */
    protected array $defaults = [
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
        protected Request $request,
        protected FileFactory $fileFactory,
        protected Users $users,
    ) {
        $this->data = Arr::override($this->defaults, Arr::undot($data));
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
     * Return user image
     *
     * @throws UserImageNotFoundException If the user image file is not a valid image
     */
    #[Getter]
    public function image(): ?Image
    {
        if ($this->image !== null) {
            return $this->image;
        }

        $path = FileSystem::joinPaths($this->config->getString('system.users.paths.images'), (string) ($this->data['image'] ?? null));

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
     * Return user role
     */
    public function role(): Role
    {
        if (!isset($this->data['role'])) {
            throw new LogicException(sprintf('User "%s" has no role assigned', $this->username()));
        }

        $role = $this->data['role'];

        if (!$this->users->roles()->has($role)) {
            throw new LogicException(sprintf('User "%s" has an invalid role assigned: "%s"', $this->username(), $role));
        }

        /** @var Role */
        return $this->users->roles()->get($role);
    }

    /**
     * Return user color scheme
     */
    public function colorScheme(): ColorScheme
    {
        return ColorScheme::from($this->data['colorScheme']);
    }

    /**
     * Return user permissions
     */
    public function permissions(): Permissions
    {
        return $this->role()->permissions();
    }

    /**
     * Authenticate the user
     *
     * @throws AuthenticationFailedException If the password verification fails
     */
    public function authenticate(
        #[SensitiveParameter]
        string $password,
    ): void {
        $this->getAuthenticator()->login($this->username(), $password);
    }

    /**
     * Return whether a given password authenticates the user
     */
    public function verifyPassword(
        #[SensitiveParameter]
        string $password,
    ): bool {
        return Password::verify($password, $this->getPasswordHash());
    }

    /**
     * Log out the user
     *
     * @throws UserNotLoggedException If the user is not currently logged in
     */
    public function logout(): void
    {
        if ($this->getAuthenticator()->getUser()?->username() !== $this->username()) {
            throw new UserNotLoggedException(sprintf('Cannot logout user "%s": user not logged', $this->username()));
        }
        $this->getAuthenticator()->logout();
    }

    /**
     * Return whether the user is logged or not
     */
    public function isLoggedIn(): bool
    {
        return $this->getAuthenticator()->getUser()?->username() === $this->username();
    }

    /**
     * Return whether the user has 'admin' role
     */
    public function isAdmin(): bool
    {
        return $this->role()->id() === 'admin';
    }

    /**
     * Return whether the user can delete a given user
     */
    public function canDeleteUser(User $user): bool
    {
        return $this->isAdmin() && $this->username() !== $user->username();
    }

    /**
     * Return whether the user can change options of a given user
     */
    public function canChangeOptionsOf(User $user): bool
    {
        return $this->isAdmin() || $this->username() === $user->username();
    }

    /**
     * Return whether the user can change the password of a given user
     */
    public function canChangePasswordOf(User $user): bool
    {
        return $this->username() === $user->username();
    }

    /**
     * Return whether the user can change the role of a given user
     */
    public function canChangeRoleOf(User $user): bool
    {
        return $this->isAdmin() && $this->username() !== $user->username();
    }

    /**
     * Save user data to file
     *
     * @throws LogicException      If the user has no username
     * @throws ValidationException If a modified value, or any value if the user is new, is not valid
     *
     * @since 2.3.0
     */
    public function save(): void
    {
        if ($this->username() === null) {
            throw new LogicException('Cannot save a user with no username assigned');
        }

        $this->app()->events()->dispatch(new UserBeforeSaveEvent($this));

        $path = FileSystem::joinPaths($this->config->getString('system.users.paths.accounts'), $this->username() . '.yaml');

        if (FileSystem::exists($path)) {
            $this->validateModified();
        } else {
            $this->setInitialValues();
            $this->validate();
        }

        Yaml::encodeToFile($this->data, $path);

        $this->modifiedKeys = [];

        $this->app()->events()->dispatch(new UserAfterSaveEvent($this));
    }

    /**
     * Delete the user account file and image
     */
    public function delete(): void
    {
        if ($this->username() === null) {
            throw new LogicException('Cannot delete a user with no username assigned');
        }

        $this->app()->events()->dispatch(new UserBeforeDeleteEvent($this));

        // Delete user file
        FileSystem::delete(FileSystem::joinPaths($this->config->getString('system.users.paths.accounts'), $this->username() . '.yaml'));

        // Delete user image if exists
        if ($this->image() !== null) {
            $this->deleteImageFile();
        }

        $this->app()->events()->dispatch(new UserAfterDeleteEvent($this));
    }

    /**
     * Delete the user image
     *
     * @throws TranslatedException If the user has no image
     */
    public function deleteImage(): void
    {
        $this->deleteImageFile();

        Arr::remove($this->data, 'image');
        $this->save();
    }

    #[Getter(export: false)]
    protected function hash(): never
    {
        throw new LogicException('Cannot access user password hash');
    }

    /**
     * Set user username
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
     * Get user password hash
     */
    protected function getPasswordHash(): string
    {
        return Arr::get($this->data, 'hash')
            ?? throw new UnexpectedValueException(sprintf('User "%s" has no password hash set', $this->username()));
    }

    /**
     * Set user password hash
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
     * Set user email
     *
     * @throws TranslatedException   If email is already used by another user
     * @throws InvalidValueException If the e-mail address is not valid
     */
    #[Setter]
    protected function setEmail(string $email): void
    {
        if (!Constraint::isEmail($email)) {
            throw new InvalidValueException(sprintf('Invalid e-mail address "%s"', $email));
        }

        if ($email !== $this->email() && $this->users->some(
            // The user itself is excluded, so that only the case of its address can be changed
            fn(User $user) => $user->username() !== $this->username() && strcasecmp((string) $user->email(), $email) === 0,
        )) {
            throw new TranslatedException(sprintf('Cannot change the email of the user "%s", the address is already used', $this->username()), 'panel.users.user.cannotChangeEmail.alreadyUsed');
        }

        $this->data['email'] = $email;
    }

    /**
     * Set user role
     *
     * @throws InvalidValueException if the role does not exist
     */
    #[Setter]
    protected function setRole(string $role): void
    {
        if (!$this->users->roles()->has($role)) {
            throw new InvalidValueException(sprintf('Role "%s" does not exist', $role));
        }

        $this->data['role'] = $role;
    }

    /**
     * Set user image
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

        // Delete old image if exists
        if ($this->image() !== null && ($image === null || $image !== $this->image()->name())) {
            $this->deleteImageFile();
        }

        Arr::set($this->data, 'image', $image);
    }

    /**
     * Delete the user image file
     *
     * @throws TranslatedException If the user has no image
     */
    protected function deleteImageFile(): void
    {
        if ($this->image() === null) {
            throw new TranslatedException('Cannot delete default user image', 'panel.user.image.cannotDelete.defaultImage');
        }

        $path = $this->image()->path();

        if (FileSystem::isFile($path, assertExists: false)) {
            FileSystem::delete($path);
        }
    }

    /**
     * Get the authenticator service
     */
    protected function getAuthenticator(): Authenticator
    {
        return $this->app()->getService(Authenticator::class);
    }
}

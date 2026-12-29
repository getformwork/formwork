<?php

namespace Formwork\Users;

use Formwork\Collections\Criteria;
use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\Store\YamlStore;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Http\Session\Session;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Events\UserAfterDeleteEvent;
use Formwork\Users\Events\UserAfterSaveEvent;
use Formwork\Users\Events\UserBeforeDeleteEvent;
use Formwork\Users\Events\UserBeforeSaveEvent;
use Formwork\Users\Exceptions\EmailAlreadyUsedException;
use Formwork\Users\Exceptions\UsernameAlreadyUsedException;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use LogicException;
use Psr\Log\LoggerInterface;

/**
 * Finds, saves and deletes the users with an account on the site
 *
 * The ID of a user is the username. Password hashes are not available in queries
 *
 * @since 3.0.0
 *
 * @extends ContentType<User, UserCollection>
 */
class Users extends ContentType
{
    /**
     * Key of the session with the username of the logged in user
     */
    public const string SESSION_LOGGED_USER_KEY = '_formwork_logged_user';

    /**
     * Users already created by username
     *
     * @var array<string, User>
     */
    private array $created = [];

    /**
     * Account files
     */
    private readonly YamlStore $store;

    public function __construct(
        string $name,
        private readonly Config $config,
        private readonly RoleCollection $roles,
        private readonly Schemes $schemes,
        private readonly Session $session,
        private readonly EventDispatcher $events,
        ?LoggerInterface $logger = null,
    ) {
        // The accounts are few and always read again, so the results of the queries are not cached
        parent::__construct($name, $schemes, logger: $logger);

        $this->store = new YamlStore($config->getString('system.users.paths.accounts'));
    }

    /**
     * Get the scheme of the users
     */
    public function scheme(): Scheme
    {
        return $this->schemes->get('users.user');
    }

    /**
     * Get a user by username, or return `null` if it does not exist
     */
    public function find(string $id): ?User
    {
        if (isset($this->created[$id])) {
            return $this->created[$id];
        }

        $data = $this->store->find($id);

        return $data !== null ? $this->load($id, $data) : null;
    }

    /**
     * Get a user by e-mail address, ignoring the case, or return `null` if it does not exist
     */
    public function findByEmail(string $email): ?User
    {
        if ($email === '') {
            return null;
        }

        foreach ($this->store->all($this->addError(...)) as $username => $data) {
            if (strcasecmp((string) ($data['email'] ?? ''), $email) === 0) {
                return $this->find($username);
            }
        }

        return null;
    }

    /**
     * Get the logged in user, or return `null` if no user is authenticated
     *
     * No session is started for visitors who have none
     */
    public function current(): ?User
    {
        if (!$this->session->isStarted() && !$this->session->hasPrevious()) {
            return null;
        }

        $username = $this->session->get(self::SESSION_LOGGED_USER_KEY);

        return is_string($username) ? $this->find($username) : null;
    }

    /**
     * Get the roles which can be assigned to the users
     */
    public function roles(): RoleCollection
    {
        return $this->roles;
    }

    /**
     * Get the titles of the roles by ID
     *
     * @return array<string, string>
     */
    public function availableRoles(): array
    {
        return $this->roles->everyItem()->title()->toArray();
    }

    /**
     * Get all the users, without reading their data twice as a query would do
     */
    public function all(): UserCollection
    {
        $users = [];

        foreach ($this->store->all($this->addError(...)) as $username => $data) {
            $users[$username] = $this->created[$username] ?? $this->load($username, $data);
        }

        return new UserCollection($users);
    }

    /**
     * Count all the users, without reading their data
     */
    public function count(?Criteria $criteria = null): int
    {
        return $criteria === null ? count($this->store->ids()) : parent::count($criteria);
    }

    /**
     * Create a new user, who is not written until they are saved
     *
     * @param array<string, mixed> $data The password is replaced by its hash
     *
     * @throws InvalidValueException If the username, the password, the e-mail address or the role is not valid
     */
    public function create(array $data = []): User
    {
        return new User($data);
    }

    /**
     * Save a user
     *
     * @throws LogicException               If the user has no username
     * @throws UsernameAlreadyUsedException If the username is already used by another user
     * @throws EmailAlreadyUsedException    If the e-mail address is already used by another user
     * @throws ValidationException          If a modified value, or any value if the user is new, is not valid
     */
    public function save(User $user): void
    {
        $username = $user->username() ?? throw new LogicException('Cannot save a user with no username assigned');

        $this->events->dispatch(new UserBeforeSaveEvent($user));

        $previousData = $this->store->find($username);

        $this->checkUsername($user, $username);
        $this->checkEmail($user, $username, $previousData['email'] ?? null);

        $user->validate(onlyModified: $previousData !== null);

        $data = $user->toStoredData();

        if ($previousData === null) {
            $this->store->insert($username, $data);
        } else {
            $this->store->update($username, $data);
        }

        $this->created[$username] = $user;

        if (($previousData['image'] ?? null) !== ($data['image'] ?? null)) {
            $this->deleteImageFile($previousData['image'] ?? null);
        }

        $this->events->dispatch(new UserAfterSaveEvent($user));
    }

    /**
     * Delete a user with their image
     *
     * @throws LogicException      If the user has no username
     * @throws TranslatedException If an event listener prevents the deletion
     */
    public function delete(User $user): void
    {
        $username = $user->username() ?? throw new LogicException('Cannot delete a user with no username assigned');

        $this->events->dispatch(new UserBeforeDeleteEvent($user));

        $image = $this->store->find($username)['image'] ?? null;

        $this->store->delete($username);

        unset($this->created[$username]);

        $this->deleteImageFile($image);

        $this->events->dispatch(new UserAfterDeleteEvent($user));
    }

    /**
     * Delete the image of a user, who is saved without it
     */
    public function deleteImage(User $user): void
    {
        $user->set('image', null);

        $this->save($user);
    }

    protected function collect(array $references): UserCollection
    {
        return new UserCollection(iterator_to_array($this->findEach($references, $this->find(...))));
    }

    protected function defaults(): array
    {
        return User::defaults();
    }

    /**
     * Read the data of all the users, sorted by username
     */
    protected function read(): iterable
    {
        foreach ($this->store->all($this->addError(...)) as $username => $data) {
            $item = [...Arr::undot($data), 'username' => $username];

            // Hashes must not be reachable by queries, not even as conditions
            unset($item['hash']);

            yield $username => $item;
        }
    }

    /**
     * Load a user from the data of the account
     *
     * @param array<string, mixed> $data
     */
    private function load(string $username, array $data): User
    {
        return $this->created[$username] = new User(account: [...$data, 'username' => $username]);
    }

    /**
     * Ensure that no other user has the same username, ignoring the case
     *
     * @throws UsernameAlreadyUsedException If the username is already used
     */
    private function checkUsername(User $user, string $username): void
    {
        $existingUsername = array_find($this->store->ids(), static fn(string $id): bool => strcasecmp($id, $username) === 0);

        if ($existingUsername !== null && $this->find($existingUsername) !== $user) {
            throw new UsernameAlreadyUsedException($username);
        }
    }

    /**
     * Ensure that no other user has the same e-mail address, only if it has been changed
     *
     * @throws EmailAlreadyUsedException If the e-mail address is already used
     */
    private function checkEmail(User $user, string $username, ?string $previousEmail): void
    {
        $email = (string) $user->email();

        if ($email !== $previousEmail && !in_array($this->findByEmail($email)?->username(), [null, $username], true)) {
            throw new EmailAlreadyUsedException($username);
        }
    }

    /**
     * Delete the file of an image, if it exists in the directory of the images of the users
     */
    private function deleteImageFile(?string $image): void
    {
        if ($image === null || $image === '') {
            return;
        }

        $imagesPath = FileSystem::resolvePath($this->config->getString('system.users.paths.images'));
        $path = FileSystem::resolvePath(FileSystem::joinPaths($imagesPath, $image));

        if (Path::isRelativeTo($path, $imagesPath) && FileSystem::isFile($path, assertExists: false)) {
            FileSystem::delete($path);
        }
    }
}

<?php

namespace Formwork\Users;

use Formwork\Authentication\Authenticator;
use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\YamlStore;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Http\Session\Session;
use Formwork\Schemes\Schemes;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Events\UserAfterDeleteEvent;
use Formwork\Users\Events\UserAfterSaveEvent;
use Formwork\Users\Events\UserBeforeDeleteEvent;
use Formwork\Users\Events\UserBeforeSaveEvent;
use Formwork\Users\Exceptions\DefaultUserImageDeletionException;
use Formwork\Users\Exceptions\EmailAlreadyUsedException;
use Formwork\Users\Exceptions\UsernameAlreadyUsedException;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use LogicException;

/**
 * Finds, saves and deletes the users with an account on the site
 *
 * The ID of a user is the username, which is also the name of the account file.
 *
 * Queries work on the data of the accounts, with the default values in place of the missing ones and without the password
 * hashes. Their results are not cached, so that these data are kept only in the account files.
 *
 * @since 3.0.0
 *
 * @extends ContentType<User, UserCollection>
 */
class Users extends ContentType
{
    /**
     * Users already created by username
     *
     * @var array<string, User>
     */
    private array $users = [];

    /**
     * Account files
     */
    private readonly YamlStore $store;

    public function __construct(
        string $name,
        private readonly Config $config,
        private readonly RoleCollection $roleCollection,
        private readonly Schemes $schemes,
        private readonly UserFactory $userFactory,
        private readonly Session $session,
        private readonly EventDispatcher $eventDispatcher,
    ) {
        parent::__construct($name);

        $this->store = new YamlStore($config->getString('system.users.paths.accounts'));
    }

    /**
     * Get a user by username, or return `null` if it does not exist
     */
    public function find(string $id): ?User
    {
        if (isset($this->users[$id])) {
            return $this->users[$id];
        }

        $data = $this->store->find($id);

        return $data !== null ? $this->create($id, $data) : null;
    }

    /**
     * Get the logged in user, or return `null` if no user is authenticated
     *
     * No session is started for visitors who have none
     */
    public function loggedIn(): ?User
    {
        if (!$this->session->isStarted() && !$this->session->hasPrevious()) {
            return null;
        }

        $username = $this->session->get(Authenticator::SESSION_LOGGED_USER_KEY);

        return is_string($username) ? $this->find($username) : null;
    }

    /**
     * Get the roles which can be assigned to the users
     */
    public function roles(): RoleCollection
    {
        return $this->roleCollection;
    }

    /**
     * Get the titles of the roles by ID
     *
     * @return array<string, string>
     */
    public function availableRoles(): array
    {
        return $this->roleCollection->everyItem()->title()->toArray();
    }

    /**
     * Get all the users, without reading their data twice as a query would do
     */
    public function all(): UserCollection
    {
        $users = [];

        foreach ($this->store->all() as $username => $data) {
            $users[$username] = $this->users[$username] ?? $this->create($username, $data);
        }

        return new UserCollection($users);
    }

    /**
     * Count all the users, without reading their data
     */
    public function count(): int
    {
        return count($this->store->ids());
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

        $this->eventDispatcher->dispatch(new UserBeforeSaveEvent($user));

        $previousData = $this->store->find($username);

        $this->checkUsername($user, $username);
        $this->checkEmail($user, $username, $previousData['email'] ?? null);

        $data = $user->dataToSave(isNew: $previousData === null);

        $this->store->write($username, $data);

        $user->markAsSaved();

        $this->users[$username] = $user;

        if (($previousData['image'] ?? null) !== ($data['image'] ?? null)) {
            $this->deleteImageFile($previousData['image'] ?? null);
        }

        $this->eventDispatcher->dispatch(new UserAfterSaveEvent($user));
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

        $this->eventDispatcher->dispatch(new UserBeforeDeleteEvent($user));

        $image = $this->store->find($username)['image'] ?? null;

        $this->store->delete($username);

        unset($this->users[$username]);

        $this->deleteImageFile($image);

        $this->eventDispatcher->dispatch(new UserAfterDeleteEvent($user));
    }

    /**
     * Delete the image of a user, who is saved without it
     *
     * @throws DefaultUserImageDeletionException If the user has no image
     */
    public function deleteImage(User $user): void
    {
        if ($user->image() === null) {
            throw new DefaultUserImageDeletionException();
        }

        $user->set('image', null);

        $this->save($user);
    }

    /**
     * @internal
     */
    public function collect(array $references): UserCollection
    {
        $users = $this->all();

        $matches = [];

        foreach ($references as $username) {
            if (($user = $users->get($username)) !== null) {
                $matches[$username] = $user;
            }
        }

        return new UserCollection($matches);
    }

    /**
     * The accounts are few and always read again
     *
     * @internal
     */
    public function revision(): ?string
    {
        return null;
    }

    /**
     * @internal
     */
    public function context(array $fields): array
    {
        return [];
    }

    /**
     * Read the data of all the users, sorted by username
     */
    protected function read(): iterable
    {
        $defaults = User::defaultValuesFor($this->schemes->get('users.user'));

        foreach ($this->store->all() as $username => $data) {
            $item = [...Arr::override($defaults, Arr::undot($data)), 'username' => $username];

            // Hashes must not be reachable by queries, not even as conditions
            unset($item['hash']);

            yield $username => $item;
        }
    }

    /**
     * Create a user from the data of the account
     *
     * @param array<string, mixed> $data
     */
    private function create(string $username, array $data): User
    {
        return $this->users[$username] = $this->userFactory->make([...$data, 'username' => $username]);
    }

    /**
     * Ensure that no other user has the same username, also with a different case as files may not be distinguished by it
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

        if ($email === '' || $email === $previousEmail) {
            return;
        }

        foreach ($this->store->all() as $id => $data) {
            if ($id !== $username && strcasecmp((string) ($data['email'] ?? ''), $email) === 0) {
                throw new EmailAlreadyUsedException($username);
            }
        }
    }

    /**
     * Delete the file of an image, if it exists in the folder of the images of the users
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

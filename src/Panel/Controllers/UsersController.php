<?php

namespace Formwork\Panel\Controllers;

use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Types\UploadField;
use Formwork\Files\FileUploader;
use Formwork\Forms\FormData;
use Formwork\Http\FileResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Response;
use Formwork\Images\Image;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Attributes\Permission;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\UserPolicy;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;

final class UsersController extends AbstractController
{
    public function __construct(
        private Container $container,
        private Users $users,
        private UserPolicy $userPolicy,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * Users@index action
     */
    #[Permission('panel.users.index')]
    public function index(): Response
    {
        return new Response($this->view('@panel.users.index', [
            'title' => $this->translate('panel.users.users'),
            'users' => $this->users->all()->sortBy('username'),
        ]));
    }

    /**
     * Users@create action
     */
    #[Permission('panel.users.create')]
    public function create(UserFactory $userFactory): RedirectResponse
    {
        $fields = $this->modal('newUser')->fields();

        $form = $this->form('new-user', $fields)
            ->processRequest($this->request);

        if (!$form->isValid()) {
            $this->panel->notify($this->translate('panel.users.user.cannotCreate.invalidFields'), 'error');
            return $this->redirect($this->generateRoute('panel.users'));
        }

        $currentUser = $this->panel->user();

        // Prevent non-admins from escalating privileges by assigning a role different from their own
        $role = $currentUser->isAdmin() ? $form->data()->get('role') : $currentUser->role()->id();

        if (!$this->users->roles()->has($role)) {
            $this->panel->notify($this->translate('panel.users.user.cannotCreate.invalidRole'), 'error');
            return $this->redirect($this->generateRoute('panel.users'));
        }

        $user = $userFactory->make([]);

        try {
            $user->setMultiple([...$form->data()->toArray(), 'role' => $role]);
            $this->users->save($user);
        } catch (TranslatedException $e) {
            $this->panel->notify($this->translate($e->getLanguageString()), 'error');
            return $this->redirectToReferer(default: $this->generateRoute('panel.users'));
        } catch (InvalidValueException $e) {
            $identifier = $e->getIdentifier() ?? 'invalidFields';
            $this->panel->notify($this->translate('panel.users.user.cannotCreate.' . $identifier), 'error');
            return $this->redirectToReferer(default: $this->generateRoute('panel.users'));
        }

        $this->panel->notify($this->translate('panel.users.user.created'), 'success');
        return $this->redirect($this->generateRoute('panel.users'));
    }

    /**
     * Users@delete action
     */
    #[Permission('panel.users.delete')]
    public function delete(RouteParams $routeParams): RedirectResponse
    {
        $user = $this->users->find($routeParams->get('user'));

        try {
            if (!$user) {
                throw new TranslatedException(sprintf('User "%s" not found', $routeParams->get('user')), 'panel.users.user.notFound');
            }
            if (!$this->userPolicy->canDelete($user, by: $this->panel->user())) {
                throw new TranslatedException(
                    sprintf('Cannot delete user "%s", you must be an administrator and the user must not be logged in', $user->username()),
                    'panel.users.user.cannotDelete',
                );
            }

            $this->users->delete($user);
        } catch (TranslatedException $e) {
            $this->panel->notify($this->translate($e->getLanguageString()), 'error');
            return $this->redirectToReferer(default: $this->generateRoute('panel.users'));
        }

        $this->panel->notify($this->translate('panel.users.user.deleted'), 'success');
        return $this->redirect($this->generateRoute('panel.users'));
    }

    /**
     * Users@deleteImage action
     */
    #[Permission('panel.users.deleteImage')]
    public function deleteImage(RouteParams $routeParams): RedirectResponse
    {
        $user = $this->users->find($routeParams->get('user'));

        if ($user === null) {
            $this->panel->notify($this->translate('panel.users.user.notFound'), 'error');
            return $this->redirectToReferer(default: $this->generateRoute('panel.users'));
        }

        if ($this->userPolicy->canEdit($user, by: $this->panel->user())) {
            try {
                $this->users->deleteImage($user);
                $this->panel->notify($this->translate('panel.user.image.deleted'), 'success');
            } catch (TranslatedException $e) {
                $this->panel->notify($this->translate($e->getLanguageString()), 'error');
            }
        } else {
            $this->panel->notify($this->translate('panel.users.user.cannotEdit', $user->username()), 'error');
        }

        return $this->redirect($this->generateRoute('panel.users.profile', ['user' => $user->username()]));
    }

    /**
     * Users@profile action
     */
    #[Permission('panel.users.profile')]
    public function profile(RouteParams $routeParams, FileUploader $fileUploader): Response
    {
        $user = $this->users->find($routeParams->get('user'));

        if ($user === null) {
            $this->panel->notify($this->translate('panel.users.user.notFound'), 'error');
            return $this->redirect($this->generateRoute('panel.users'));
        }

        $fields = $user->fields();

        // Hide password field if the user cannot change it
        $fields->get('password')?->set('visible', $this->userPolicy->canChangePassword($user, by: $this->panel->user()));

        // Disable role field if it cannot be changed
        $fields->get('role')?->set('disabled', !$this->userPolicy->canChangeRole($user, by: $this->panel->user()));

        $form = $this->form('user-profile', $fields)
            ->processRequest($this->request, uploadFiles: false, preserveEmpty: false);

        if ($form->isSubmitted()) {
            // Ensure that options can be changed
            if (!$this->userPolicy->canEdit($user, by: $this->panel->user())) {
                $this->panel->notify($this->translate('panel.users.user.cannotEdit', $user->username()), 'error');
            } elseif (!$form->isValid()) {
                $this->panel->notify($this->translate('panel.users.user.cannotEdit.invalidFields'), 'error');
            } else {
                try {
                    // Handle image upload
                    $image = null;
                    $imageField = $form->fields()->get('image');
                    if ($imageField instanceof UploadField && !$imageField->isEmpty()) {
                        $image = $this->uploadUserImage($imageField, $fileUploader);
                    }

                    $this->updateUser($user, $form->data(), $image);
                    $this->panel->notify($this->translate('panel.users.user.edited'), 'success');
                } catch (TranslatedException $e) {
                    $this->panel->notify($this->translate($e->getLanguageString(), $user->username()), 'error');
                } catch (InvalidValueException $e) {
                    $identifier = $e->getIdentifier() ?? 'invalidFields';
                    $this->panel->notify($this->translate('panel.users.user.cannotEdit.' . $identifier), 'error');
                }
            }

            return $this->redirect($this->generateRoute('panel.users.profile', ['user' => $user->username()]));
        }

        return new Response($this->view('@panel.users.profile', [
            'title'   => $this->translate('panel.users.userProfile', $user->username()),
            'user'    => $user,
            'canEdit' => $this->userPolicy->canEdit($user, by: $this->panel->user()),
            'fields'  => $form->fields(),
            ...$this->getPreviousAndNextUser($user),
        ]), $form->getResponseStatus());
    }

    /**
     * Users@images action
     */
    #[Permission('panel.users.images')]
    public function images(RouteParams $routeParams): Response
    {
        $imagesPath = FileSystem::resolvePath($this->config->getString('system.users.paths.images'));
        $path = FileSystem::resolvePath(FileSystem::joinPaths($imagesPath, $routeParams->get('image')));

        if (Path::isRelativeTo($path, $imagesPath) && FileSystem::isFile($path, assertExists: false)) {
            return new FileResponse($path, headers: ['Cache-Control' => 'private, max-age=31536000, immutable'], autoEtag: true, autoLastModified: true);
        }

        return $this->forward(ErrorsController::class, 'notFound');
    }

    /**
     * Upload a new image for a user
     */
    private function uploadUserImage(UploadField $uploadField, FileUploader $fileUploader): ?Image
    {
        $imagesPath = FileSystem::joinPaths($this->config->getString('system.users.paths.images'));

        $files = $uploadField->isMultiple() ? $uploadField->value() : [$uploadField->value()];

        if ($files === []) {
            return null;
        }

        $file = $fileUploader->upload(
            $files[0],
            $imagesPath,
            FileSystem::randomName(),
            $uploadField->acceptMimeTypes(),
        );

        if (!($file instanceof Image)) {
            return null;
        }

        $userImageSize = $this->config->getInt('system.panel.userImageSize');

        // Square off uploaded image
        $file->square($userImageSize)->save();

        $this->panel->notify($this->translate('panel.user.image.uploaded'), 'success');

        return $file;
    }

    /**
     * Update user data from form
     */
    private function updateUser(User $user, FormData $formData, ?Image $image = null): void
    {
        // Ensure that password can be changed
        if ($formData->has('password') && !$this->userPolicy->canChangePassword($user, by: $this->panel->user())) {
            throw new TranslatedException(sprintf('Cannot change the password of %s', $user->username()), 'panel.users.user.cannotChangePassword');
        }

        // Ensure that user role can be changed
        if ($formData->has('role') && $formData->get('role') !== $user->role()->id() && !$this->userPolicy->canChangeRole($user, by: $this->panel->user())) {
            throw new TranslatedException(sprintf('Cannot change the role of %s', $user->username()), 'panel.users.user.cannotChangeRole');
        }

        $data = $formData->toArray();

        if ($image !== null) {
            $data['image'] = $image;
        }

        $user->setMultiple($data);

        $this->users->save($user);
    }

    /**
     * Get previous and next user of a given user
     *
     * @return array{previousUser: ?User, nextUser: ?User}
     */
    private function getPreviousAndNextUser(User $user): array
    {
        $users = $this->users->all()->sortBy('username');

        $userIndex = $users->indexOf($user);

        return [
            'previousUser' => $users->nth($userIndex - 1),
            'nextUser'     => $users->nth($userIndex + 1),
        ];
    }
}

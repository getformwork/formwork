<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['changes', 'deleteUser', 'deleteUserImage']) ?>

<form method="post" enctype="multipart/form-data" data-form="user-profile-form">
    <?php $this->insert('@panel._header', ['icon' => 'user', 'title' => $this->translate('user.user'), 'actions' => 'users.profile.header', 'context' => ['user' => $user, 'previousUser' => $previousUser, 'nextUser' => $nextUser]]) ?>
    <section class="section user-summary">
        <div class="user-summary-image">
            <?= $this->insert('@panel._user-image', ['user' => $user]) ?>
            <?php if ($panel->user()->canChangeOptionsOf($user) && $user->image()) : ?>
                <div class="dropdown">
                    <button type="button" class="button button-link dropdown-button" title="<?= $this->translate('panel.user.image.actions') ?>" data-dropdown="dropdown-user-image"><?= $this->icon('ellipsis-v') ?></button>
                    <div class="dropdown-menu" id="dropdown-user-image">
                        <button type="button" class="dropdown-item" data-modal="deleteUserImageModal" data-modal-action="<?= $panel->uri("/users/{$user->username()}/image/delete/") ?>"><?= $this->icon('user-image-slash') ?> <?= $this->translate('panel.user.image.delete') ?></button>
                    </div>
                </div>
            <?php endif ?>
        </div>
        <div class="user-summary-data">
            <div class="h3 mb-0"><?= $this->escape($user->fullname()) ?></div>
            <div class="text-color-gray-medium mb-4"><?= $this->escape($user->username()) ?></div>
            <div class="mb-2"><a href="mailto:<?= $user->email() ?>"><?= $this->escape($user->email()) ?></a></div>
            <div class="text-size-sm mb-2"><strong><?= $this->translate('user.role') ?>:</strong> <?= $this->escape($user->role()->title()) ?></div>
            <div class="text-size-sm"><strong><?= $this->translate('panel.user.lastAccess') ?>:</strong> <?= is_null($user->lastAccess()) ? '&infin;' : $this->datetime($user->lastAccess()) ?></div>
        </div>
    </section>
    <?php if ($panel->user()->canChangeOptionsOf($user)) : ?>
        <?php $this->insert('@panel.fields', ['fields' => $fields]) ?>
        <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php endif ?>
</form>
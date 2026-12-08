<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['newUser', 'deleteUser']) ?>

<?php $this->insert('@panel._header', ['icon' => 'users', 'title' => $this->translate('panel.users.users'), 'badge' => $users->count(), 'actions' => 'users.index.header']) ?>

<section class="section">
    <div class="users-list-headers" aria-hidden="true">
        <div class="users-headers-cell user-fullname truncate"><?= $this->translate('user.fullname') ?></div>
        <div class="users-headers-cell user-username truncate"><?= $this->translate('user.username') ?></div>
        <div class="users-headers-cell user-email truncate show-from-md"><?= $this->translate('user.email') ?></div>
        <div class="users-headers-cell user-last-access truncate show-from-sm"><?= $this->translate('panel.user.lastAccess') ?></div>
        <div class="users-headers-cell user-actions"><span class="show-from-xs mr-6"><?= $this->translate('panel.user.actions') ?></span></div>
    </div>
    <div class="users-list">
        <?php foreach ($users as $user) : ?>
            <div class="users-item">
                <div class="users-item-cell user-fullname">
                    <?= $this->insert('@panel._user-image', ['user' => $user, 'class' => 'user-image']) ?>
                    <a href="<?= $panel->uri("/users/{$user->username()}/profile/") ?>"><?= $this->escape($user->fullname()) ?></a>
                </div>
                <div class="users-item-cell user-username truncate"><?= $this->escape($user->username()) ?></div>
                <div class="users-item-cell user-email truncate show-from-md"><?= $this->escape($user->email()) ?></div>
                <div class="users-item-cell user-last-access truncate show-from-sm"><?= is_null($user->lastAccess()) ? '&infin;' : $this->datetime($user->lastAccess()) ?></div>
                <div class="users-item-cell user-actions">
                    <?php $this->insert('@panel._actions', ['group' => 'users.index.item', 'context' => ['user' => $user], 'instance' => $user->username()]) ?>
                </div>
            </div>
        <?php endforeach ?>
    </div>
</section>
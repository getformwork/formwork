<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['changes', 'deleteUser', 'deleteUserImage']) ?>

<form method="post" enctype="multipart/form-data" data-form="user-profile-form">
    <?php $this->insert('@panel._header', ['icon' => 'user', 'title' => $this->translate('user.user'), 'actions' => 'users.profile.header', 'context' => ['user' => $user, 'previousUser' => $previousUser, 'nextUser' => $nextUser]]) ?>
    <?php $this->insert('@panel._sections', ['group' => 'users.profile', 'context' => ['user' => $user]]) ?>
    <?php if ($panel->user()->canChangeOptionsOf($user)) : ?>
        <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php endif ?>
</form>
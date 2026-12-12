<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['newUser', 'deleteUser']) ?>

<?php $this->insert('@panel._header', ['icon' => 'users', 'title' => $this->translate('panel.users.users'), 'badge' => $users->count(), 'actions' => 'users.index.header']) ?>

<?php $this->insert('@panel._sections', ['group' => 'users.index']) ?>

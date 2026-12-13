<?php if ($notification = $panel->notifications()->first()) : ?>
    <?php if (($type = $notification->type()->value) === 'error') : ?>
        <div class="login-notification-danger"><?= $this->icon('exclamation-octagon') ?> <?= $this->escape($notification->text()) ?></div>
    <?php elseif ($type === 'warning') : ?>
        <div class="login-notification-warning"><?= $this->icon('exclamation-triangle') ?> <?= $this->escape($notification->text()) ?></div>
    <?php elseif ($type === 'success') : ?>
        <div class="login-notification-success"><?= $this->icon('check-circle') ?> <?= $this->escape($notification->text()) ?></div>
    <?php else : ?>
        <div class="login-notification-info"><?= $this->icon('info-circle') ?> <?= $this->escape($notification->text()) ?></div>
    <?php endif ?>
<?php endif ?>

<div class="header">
    <?php if (isset($heading)) : ?>
        <?= $heading ?>
    <?php else : ?>
        <div class="header-icon"><?= $this->icon($icon) ?></div>
        <div class="header-title"><?= $this->escape($title) ?><?php if (isset($badge)) : ?> <span class="badge"><?= $this->escape((string) $badge) ?></span><?php endif ?></div>
    <?php endif ?>
    <?php if (isset($actions)) : ?>
        <div>
            <?php $this->insert('@panel._actions', ['group' => $actions, 'context' => $context ?? [], 'instance' => null, 'itemClass' => null]) ?>
        </div>
    <?php endif ?>
</div>

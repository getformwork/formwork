<?php $this->layout('@panel.panel') ?>
<form method="post" enctype="multipart/form-data" data-form="plugin-form">
    <?php $this->insert('@panel._header', ['icon' => 'puzzle-piece', 'title' => $this->translate('plugin.plugin'), 'actions' => 'plugins.plugin.header', 'context' => ['plugin' => $plugin, 'previousPlugin' => $previousPlugin, 'nextPlugin' => $nextPlugin]]) ?>

    <section class="section">
        <div>
            <span class="h3"><?= $this->escape($plugin->manifest()->title() ?? $plugin->name()) ?></span>
            <?php if ($plugin->manifest()->version()): ?><span><?= $this->escape($plugin->manifest()->version()) ?></span><?php endif ?>
        </div>
        <?php if ($plugin->manifest()->description()) : ?>
            <p><?= $this->escape($plugin->manifest()->description()) ?></p>
        <?php endif ?>
        <?php if ($plugin->manifest()->author()) : ?>
            <div class="text-size-sm"><strong><?= $this->translate('plugin.author') ?>:</strong> <?= $this->escape($plugin->manifest()->author()) ?></div>
        <?php endif ?>
        <?php if ($plugin->manifest()->homepage()) : ?>
            <div class="text-size-sm"><strong><?= $this->translate('plugin.homepage') ?>:</strong> <a target="_blank" rel="noreferrer noopener" href="<?= $this->escapeAttr($plugin->manifest()->homepage()) ?>"><?= $this->escape($plugin->manifest()->homepage()) ?></a></div>
        <?php endif ?>
        <?php if ($plugin->manifest()->license()) : ?>
            <div class="text-size-sm"><strong><?= $this->translate('plugin.license') ?>:</strong> <?= $this->escape($plugin->manifest()->license()) ?></div>
        <?php endif ?>
        <fieldset class="form-togglegroup mt-8 mb-0">
            <label class="form-label">
                <input class="form-input plugin-status-toggle" type="radio" name="enabled" value="1" <?= $plugin->isEnabled() ? 'checked' : '' ?> data-form-ignore="true" data-action="<?= $panel->uri("/plugins/{$plugin->id()}/enable/") ?>"><span><?= $this->translate('plugin.status.enabled') ?></span>
            </label>
            <label class="form-label">
                <input class="form-input plugin-status-toggle" type="radio" name="enabled" value="0" <?= !$plugin->isEnabled() ? 'checked' : '' ?> data-form-ignore="true" data-action="<?= $panel->uri("/plugins/{$plugin->id()}/disable/") ?>"><span><?= $this->translate('plugin.status.disabled') ?></span>
            </label>
        </fieldset>
    </section>

    <?php if (!$fields->isEmpty()): ?>
        <?php $this->insert('@panel.fields', ['fields' => $fields]) ?>
    <?php endif ?>
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
</form>
<?php $this->layout('@panel.panel') ?>
<form method="post" enctype="multipart/form-data" data-form="plugin-form">
    <?php $this->insert('@panel._header', ['icon' => 'puzzle-piece', 'title' => $this->translate('plugin.plugin'), 'actions' => 'plugins.plugin.header', 'context' => ['plugin' => $plugin, 'previousPlugin' => $previousPlugin, 'nextPlugin' => $nextPlugin]]) ?>
    <?php $this->insert('@panel._sections', ['group' => 'plugins.plugin', 'context' => ['plugin' => $plugin, 'fields' => $fields]]) ?>
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
</form>
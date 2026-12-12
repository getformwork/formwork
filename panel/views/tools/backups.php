<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->add('deleteFile') ?>

<?php $this->insert('@panel._header', ['icon' => 'toolbox', 'title' => $this->translate('panel.tools.tools')]) ?>

<?php $this->insert('@panel._navigation.tabs', ['items' => $panel->navigation()->get('tools')->children(), 'current' => 'backups']) ?>

<div data-view="backups">
    <?php $this->insert('@panel._sections', ['group' => 'tools.backups', 'context' => ['backups' => $backups]]) ?>
</div>

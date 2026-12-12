<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->add('clearLog') ?>

<?php $this->insert('@panel._header', ['icon' => 'toolbox', 'title' => $this->translate('panel.tools.tools')]) ?>

<?php $this->insert('@panel._navigation.tabs', ['items' => $panel->navigation()->get('tools')->children(), 'current' => 'logs']) ?>

<div data-view="logs">
    <?php $this->insert('@panel._sections', ['group' => 'tools.logs']) ?>
</div>

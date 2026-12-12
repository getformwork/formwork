<?php $this->layout('@panel.panel') ?>

<?php $this->insert('@panel._header', ['icon' => 'toolbox', 'title' => $this->translate('panel.tools.tools')]) ?>

<?php $this->insert('@panel._navigation.tabs', ['items' => $panel->navigation()->get('tools')->children(), 'current' => 'info']) ?>

<div>
    <?php $this->insert('@panel._sections', ['group' => 'tools.info']) ?>
</div>

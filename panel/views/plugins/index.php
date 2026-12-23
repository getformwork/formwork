<?php $this->layout('@panel.panel') ?>

<?php $this->insert('@panel._header', ['icon' => 'puzzle-piece', 'title' => $this->translate('panel.plugins.plugins'), 'badge' => count($plugins)]) ?>

<?php $this->insert('@panel._sections', ['group' => 'plugins.index']) ?>

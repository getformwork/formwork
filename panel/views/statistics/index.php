<?php $this->layout('@panel.panel') ?>

<?php $this->insert('@panel._header', ['icon' => 'chart-line', 'title' => $this->translate('panel.statistics.statistics'), 'actions' => 'statistics.index.header']) ?>

<?php $this->insert('@panel._sections', ['group' => 'statistics.index']) ?>

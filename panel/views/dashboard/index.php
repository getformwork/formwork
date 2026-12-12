<?php $this->layout('@panel.panel') ?>

<div data-view="dashboard">
    <?php $this->insert('@panel._header', ['icon' => 'home', 'title' => $this->translate('panel.dashboard.dashboard')]) ?>

    <?php $this->insert('@panel._sections', ['group' => 'dashboard.index']) ?>
</div>

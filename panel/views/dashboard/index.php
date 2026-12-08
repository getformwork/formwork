<?php $this->layout('@panel.panel') ?>

<div data-view="dashboard">
    <?php $this->insert('@panel._header', ['icon' => 'home', 'title' => $this->translate('panel.dashboard.dashboard')]) ?>

    <div class="row">
        <div class="col-md-1-3">
            <section class="section">
                <span class="h4"><?= $this->translate('panel.dashboard.welcome') ?></span>
            </section>
            <section class="section">
                <div class="section-header">
                    <div class="caption"><?= $this->translate('panel.dashboard.quickActions') ?></div>
                </div>
                <?php $this->insert('@panel._actions', ['group' => 'dashboard.welcome.toolbar', 'itemClass' => 'mb-4']) ?>
            </section>
        </div>
        <div class="col-md-2-3">
            <section class="section">
                <div class="row">
                    <div class="col-xs-1-2">
                        <div class="section-header">
                            <div class="caption"><?= $this->translate('panel.dashboard.statistics') ?></div>
                        </div>
                    </div>
                    <div class="col-xs-1-2">
                        <div class="ct-legend ct-legend-right">
                            <span class="ct-legend-label ct-series-a mr-8"><?= $this->icon('circle-small-fill') ?> <?= $this->translate('panel.dashboard.statistics.visits') ?></span>
                            <span class="ct-legend-label ct-series-b"><?= $this->icon('circle-small-fill') ?> <?= $this->translate('panel.dashboard.statistics.uniqueVisitors') ?></span>
                        </div>
                    </div>
                </div>
                <div class="dashboard-chart ct-chart is-loading" data-chart-data="<?= $this->escapeAttr($statistics) ?>"></div>
            </section>
        </div>
    </div>
    <section class="section">
        <div class="section-header">
            <div class="caption"><?= $this->translate('panel.dashboard.lastModifiedPages') ?></div>
        </div>
        <?= $lastModifiedPages ?>
    </section>
</div>

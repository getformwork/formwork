<section class="section">
    <div class="row">
        <div class="col-xs-1-2">
            <div class="section-header">
                <span class="caption"><?= $this->translate('panel.dashboard.statistics') ?></span>
            </div>
        </div>
        <div class="col-xs-1-2">
            <div class="ct-legend ct-legend-right">
                <span class="ct-legend-label ct-series-a mr-8"><?= $this->icon('circle-small-fill') ?> <?= $this->translate('panel.dashboard.statistics.visits') ?></span>
                <span class="ct-legend-label ct-series-b"><?= $this->icon('circle-small-fill') ?> <?= $this->translate('panel.dashboard.statistics.uniqueVisitors') ?></span>
            </div>
        </div>
    </div>
    <div class="statistics-chart ct-chart is-loading" data-chart-data="<?= $this->escapeAttr($statistics) ?>"></div>
</section>

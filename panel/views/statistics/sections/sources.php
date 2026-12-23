<table class="table table-bordered table-striped table-hoverable text-size-sm">
    <thead>
        <tr>
            <th class="table-header"><?= $this->translate('panel.statistics.sources.site') ?></th>
            <th class="table-header truncate text-align-right" style="width: 4rem"><?= $this->translate('panel.statistics.visits') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($sources as $source => $views) : ?>
            <tr>
                <td class="table-cell statistics-histogram-cell" style="--percentage: <?= round($views / $totalSources * 100, 2) ?>%">
                    <div class="truncate"><?= $this->icon('globe') ?> <?= $this->escape($source) ?: $this->translate('panel.statistics.sources.direct') ?></div>
                </td>
                <td class="table-cell text-align-right"><?= $views ?></td>
            </tr>
        <?php endforeach ?>
    </tbody>
</table>

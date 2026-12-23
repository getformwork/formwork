<table class="table table-bordered table-striped table-hoverable text-size-sm">
    <thead>
        <tr>
            <th class="table-header"><?= $this->translate('panel.statistics.devices.type') ?></th>
            <th class="table-header truncate text-align-right" style="width: 4rem"><?= $this->translate('panel.statistics.visits') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($devices as $device => $views) : ?>
            <tr>
                <td class="table-cell statistics-histogram-cell" style="--percentage: <?= round($views / $totalDevices * 100, 2) ?>%">
                    <div class="truncate"><?= $this->icon($device) ?> <?= $this->translate("panel.statistics.devices.type.{$device}") ?></div>
                </td>
                <td class="table-cell text-align-right"><?= $views ?></td>
            </tr>
        <?php endforeach ?>
    </tbody>
</table>

<table id="backups-table" class="table table-bordered table-hoverable text-size-sm">
    <thead>
        <tr>
            <th class="table-header truncate" style="width: 100%"><?= $this->translate('panel.tools.backup.file') ?></th>
            <th class="table-header truncate text-align-center show-from-md" style="width: 25%"><?= $this->translate('panel.tools.backup.date') ?></th>
            <th class="table-header truncate text-align-center show-from-sm" style="width: 15%"><?= $this->translate('panel.tools.backup.size') ?></th>
            <th class="table-header text-align-center" style="width: 15%"><?= $this->translate('panel.tools.backup.actions') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($backups as $backup) : ?>
            <?php $this->insert('@panel._tools.backups.row', ['backup' => $backup]) ?>
        <?php endforeach ?>
    </tbody>
</table>

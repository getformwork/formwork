<?php $encodedName = rawurlencode(base64_encode($backup->name())) ?>
<tr>
    <td class="table-cell truncate"><?= $this->icon('file-archive') ?> <a href="<?= $panel->uri("/backup/download/{$encodedName}/") ?>"><?= $this->escape($backup->name()) ?></a></td>
    <td class="table-cell truncate text-align-center show-from-md"><?= $this->datetime($backup->lastModifiedTime()) ?></td>
    <td class="table-cell truncate text-align-center show-from-sm"><?= $backup->size() ?></td>
    <td class="table-cell text-align-center">
        <?php $this->insert('@panel._actions', ['group' => 'tools.backups.item', 'context' => ['backup' => $backup], 'instance' => $encodedName]) ?>
    </td>
</tr>

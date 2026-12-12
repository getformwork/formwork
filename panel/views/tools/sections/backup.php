<?php $this->insert('@panel._actions', ['group' => 'tools.backups.toolbar']) ?>
<p class="mt-4 mb-0"><?= $this->translate('panel.tools.latestBackup') ?> <span class="text-bold backup-last-time"><?= $backups->isEmpty() ? $this->translate('date.never') : $this->timedistance($backups->first()->lastModifiedTime()) ?></span></p>

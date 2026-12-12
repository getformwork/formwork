<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['changes', 'renameFile', 'deleteFile']) ?>

<form method="post" enctype="multipart/form-data" data-form="file-form">
    <?php $this->define('heading') ?>
    <div class="min-w-0 flex-grow-1">
        <div class="flex">
            <div class="header-icon"><?= $this->icon(is_null($file->type()) ? 'file' : "file-{$file->type()}") ?></div>
            <div class="header-title truncate"><?= $this->escape($file->name()) ?></div>
        </div>
        <div class="truncate">
            <?php if ($model->getModelIdentifier() === 'page'): ?>
                <a class="link-secondary text-size-sm" href="<?= $panel->uri('/pages/' . trim($model->route(), '/') . '/edit/') ?>"><span class="mr-2"><?= $this->icon($model->icon()) ?></span><?= $this->escape($model->title()) ?></a>
            <?php endif ?>
            <?php if ($model->getModelIdentifier() === 'site') : ?>
                <a class="link-secondary text-size-sm" href="<?= $panel->uri('/files/') ?>"><span class="mr-2"><?= $this->icon('globe') ?></span><?= $this->translate('panel.options.site') ?></a>
            <?php endif ?>
        </div>
    </div>
    <?php $this->end() ?>
    <?php $this->insert('@panel._header', ['heading' => $this->block('heading'), 'actions' => 'files.edit.header', 'context' => ['file' => $file, 'model' => $model, 'previousFile' => $previousFile, 'nextFile' => $nextFile]]) ?>
    <?php $this->insert('@panel._sections', ['group' => 'files.edit', 'context' => ['file' => $file, 'model' => $model]]) ?>
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
</form>
<div class="row">
    <div class="col-sm-1-2 col-md-1-4 mb-4">
        <div class="file-info-entry-title"><?= $this->translate('panel.files.info.mimeType') ?>:</div>
        <?= $file->mimeType() ?>
    </div>
    <div class="col-sm-1-2 col-md-1-4 mb-4">
        <div class="file-info-entry-title"><?= $this->translate('panel.files.info.size') ?>:</div>
        <?= $file->size() ?>
    </div>
    <div class="col-sm-1-2 col-md-1-4 mb-4">
        <div class="file-info-entry-title"><?= $this->translate('panel.files.info.lastModifiedTime') ?>:</div>
        <?= $this->datetime($file->lastModifiedTime()) ?>
    </div>
    <div class="col-sm-1-2 col-md-1-4 mb-4">
        <div class="file-info-entry-title"><?= $this->translate('panel.files.info.uri') ?>:</div>
        <a class="file-info-entry-uri" href="<?= $file->uri() ?>"><?= $this->escape($file->uri()) ?></a>
    </div>
    <?php if ($file->type() === 'image') : ?>
        <?php $this->insert('@panel._files.images.info.info', ['file' => $file]) ?>
    <?php endif ?>
</div>

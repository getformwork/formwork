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
    <?php if ($file->type() === 'image') : ?>
        <div class="sections">
            <section class="section">
                <div class="section-header">
                    <span class="caption"><?= $this->translate('panel.files.preview') ?></span>
                </div>
                <div class="section-content file-preview-container">
                    <a class="file-preview-link" href="<?= $file->uri() ?>"><img class="<?= $this->classes(['file-preview-image', 'has-no-width' => $file->mimeType() === 'image/svg+xml' && $file->info()->width() === 0]) ?>" src="<?= $file->uri() ?>"></a>
                </div>
            </section>
        </div>
    <?php endif ?>
    <?php if ($file->type() === 'video') : ?>
        <section class="section">
            <div class="section-header">
                <span class="caption"><?= $this->translate('panel.files.preview') ?></span>
            </div>
            <div class="section-content file-preview-container">
                <video class="file-preview-video" controls playsinline>
                    <source src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
                </video>
            </div>
        </section>
    <?php endif ?>
    <?php if ($file->type() === 'audio') : ?>
        <section class="section">
            <div class="section-header">
                <span class="caption"><?= $this->translate('panel.files.preview') ?></span>
            </div>
            <div class="section-content file-preview-container">
                <audio class="file-preview-audio" controls>
                    <source src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
                </audio>
            </div>
        </section>
    <?php endif ?>
    <?php if ($file->type() === 'pdf') : ?>
        <section class="section">
            <div class="section-header">
                <span class="caption"><?= $this->translate('panel.files.preview') ?></span>
            </div>
            <div class="section-content file-preview-container">
                <embed class="file-preview-pdf" src="<?= $file->uri() ?>" type="<?= $file->mimeType() ?>" />
            </div>
        </section>
    <?php endif ?>
    <section class="section">
        <div class="section-header">
            <span class="caption"><?= $this->translate('panel.files.info') ?></span>
        </div>
        <div class="section-content">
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
        </div>
    </section>
    <?php if ($file->type() === 'image') : ?>
        <?php if ($file->hasExifData() && $file->getExifData()->hasPositionData()) : ?>
            <section class="section collapsible">
                <div class="section-header">
                    <button type="button" class="button section-toggle mr-2" title="<?= $this->translate('panel.sections.toggle') ?>" aria-label="<?= $this->translate('panel.sections.toggle') ?>"><?= $this->icon('chevron-up') ?></button>
                    <span class="caption"><?= $this->translate('panel.files.position') ?></span>
                </div>
                <div class="section-content">
                    <?php $this->insert('@panel._files.images.position.map', ['exif' => $file->getExifData()]) ?>
                </div>
            </section>
        <?php endif ?>
        <?php if ($file->hasExifData()) : ?>
            <section class="section collapsible collapsed">
                <div class="section-header">
                    <button type="button" class="button section-toggle mr-2" title="<?= $this->translate('panel.sections.toggle') ?>" aria-label="<?= $this->translate('panel.sections.toggle') ?>"><?= $this->icon('chevron-up') ?></button>
                    <span class="caption"><?= $this->translate('panel.files.exif') ?></span>
                </div>
                <div class="section-content">
                    <?php $this->insert('@panel._files.images.exif.data', ['exif' => $file->getExifData()]) ?>
                </div>
            </section>
        <?php endif ?>
    <?php endif ?>
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php if (!$file->fields()->isEmpty()): ?>
        <?php $this->insert('@panel.fields', ['fields' => $file->fields()]) ?>
    <?php endif ?>
</form>
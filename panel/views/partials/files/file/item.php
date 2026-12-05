<div class="files-item" role="row" data-filename="<?= $file->name() ?>" draggable="true">
    <?php if ($file->type() === 'image') : ?>
        <img class="file-thumbnail" data-src="<?= $file->square(300, 'contain')->process(forceCache: true, ignoreUnsupportedTransforms: true)->uri() ?>" loading="lazy" alt="">
    <?php endif ?>
    <?php if ($file->type() === 'video') : ?>
        <video class="file-thumbnail" data-src="<?= $file->uri() ?>" preload="metadata" aria-hidden="true"></video>
    <?php endif ?>
    <div class="files-item-cell file-icon" role="cell"><?= $this->icon(is_null($file->type()) ? 'file' : "file-{$file->type()}") ?></div>
    <div class="files-item-cell file-name truncate" role="cell"><a href="<?= $this->uri($app->router()->generate('panel.files.edit', ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()])) ?>"><?= $this->escape($file->name()) ?></a></div>
    <?php if (in_array('parent', $columns, true)) : ?>
        <div class="files-item-cell file-parent truncate show-from-lg" role="cell">
            <?php if ($model->getModelIdentifier() === 'page'): ?>
                <a class="link-secondary" href="<?= $panel->uri('/pages/' . trim($model->route(), '/') . '/edit/') ?>"><span class="mr-2"><?= $this->icon($model->icon()) ?></span><span class="file-parent-title"><?= $this->escape($model->title()) ?></span></a>
            <?php endif ?>
            <?php if ($model->getModelIdentifier() === 'site') : ?>
                <a class="link-secondary" href="<?= $panel->uri('/files/') ?>"><span class="mr-2"><?= $this->icon('globe') ?></span><span class="file-parent-title"><?= $this->translate('panel.options.site') ?></span></a>
            <?php endif ?>
        </div>
    <?php endif ?>
    <?php if (in_array('date', $columns, true)) : ?>
        <div class="files-item-cell file-date truncate show-from-lg" role="cell"><?= $this->datetime($file->lastModifiedTime()) ?></div>
    <?php endif ?>
    <?php if (in_array('size', $columns, true)) : ?>
        <div class="files-item-cell file-size truncate show-from-lg" role="cell"><?= $file->size() ?></div>
    <?php endif ?>
    <div class="files-item-cell file-actions" role="cell">
        <div class="dropdown">
            <button type="button" class="button button-link dropdown-button" title="<?= $this->translate('panel.files.actions') ?>" aria-label="<?= $this->translate('panel.files.actions') ?>" data-dropdown="dropdown-<?= $file->hash() ?>"><?= $this->icon('ellipsis-v') ?></button>
            <div class="dropdown-menu" id="dropdown-<?= $file->hash() ?>">
                <a class="dropdown-item" data-command="infoFile" href="<?= $this->uri($app->router()->generate('panel.files.edit', ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()])) ?>"><?= $this->icon('info-circle') ?> <?= $this->translate('panel.files.info') ?></a>
                <a class="dropdown-item" data-command="previewFile" href="<?= $file->uri() ?>" target="formwork-preview-file-<?= $file->hash() ?>"><?= $this->icon('eye') ?> <?= $this->translate('panel.pages.previewFile') ?></a>
                <hr class="dropdown-separator">
                <?php if ($panel->user()->permissions()->has('panel.pages.renameFiles')) : ?>
                    <button type="button" class="dropdown-item" data-command="renameFile" data-modal="renameFileItemModal" data-action="<?= $this->uri($app->router()->generate('panel.files.rename', ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()])) ?>"><?= $this->icon('input-text') ?> <?= $this->translate('panel.pages.renameFile') ?></button>
                <?php endif ?>
                <?php if ($panel->user()->permissions()->has('panel.pages.replaceFiles')) : ?>
                    <button type="button" class="dropdown-item" data-command="replaceFile" data-action="<?= $this->uri($app->router()->generate('panel.files.replace', ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()])) ?>" data-mimetype="<?= $file->mimeType() ?>"><?= $this->icon('cloud-upload') ?> <?= $this->translate('panel.pages.replaceFile') ?></button>
                <?php endif ?>
                <?php if ($panel->user()->permissions()->has('panel.pages.deleteFiles')) : ?>
                    <hr class="dropdown-separator">
                    <button type="button" class="dropdown-item" data-command="deleteFile" data-modal="deleteFileItemModal" data-action="<?= $this->uri($app->router()->generate('panel.files.delete', ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()])) ?>"><?= $this->icon('trash') ?> <?= $this->translate('panel.pages.deleteFile') ?></button>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>

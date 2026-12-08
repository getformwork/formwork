<?php $this->layout('@panel.panel') ?>
<?php $this->modals()->add('uploadFile') ?>

<div data-view="files">
    <?php $this->insert('@panel._header', ['icon' => 'files', 'title' => $this->translate('panel.files.files'), 'actions' => 'files.index.header']) ?>

    <div class="section">
        <div class="section-content">
            <?php $this->insert('@panel._files.file.list', ['name' => 'view-files', 'files' => $files, 'columns' => ['parent', 'date', 'size']]) ?>
        </div>
    </div>
</div>

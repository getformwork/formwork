<?php $this->layout('@panel.panel') ?>
<?php $this->modals()->add('uploadFile') ?>

<div data-view="files">
    <?php $this->insert('@panel._header', ['icon' => 'files', 'title' => $this->translate('panel.files.files'), 'actions' => 'files.index.header']) ?>

    <?php $this->insert('@panel._sections', ['group' => 'files.index']) ?>
</div>

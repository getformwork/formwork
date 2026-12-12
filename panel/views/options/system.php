<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->add('changes') ?>

<form method="post" enctype="multipart/form-data" class="options-form" data-form="system-options-form">
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php $this->insert('@panel._header', ['icon' => 'gear', 'title' => $this->translate('panel.options.options'), 'actions' => 'options.system.header']) ?>
    <?php $this->insert('@panel._navigation.tabs', ['items' => $panel->navigation()->get('options')->children(), 'current' => 'system']) ?>
    <div>
        <?php $this->insert('@panel._sections', ['group' => 'options.system']) ?>
    </div>
</form>

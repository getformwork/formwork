<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->add('changes') ?>

<form method="post" enctype="multipart/form-data" class="options-form" data-form="site-options-form">
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php $this->insert('@panel._header', ['icon' => 'gear', 'title' => $this->translate('panel.options.options'), 'actions' => 'options.site.header']) ?>
    <?php $this->insert('@panel._navigation.tabs', ['items' => $panel->navigation()->get('options')->children(), 'current' => 'site']) ?>
    <div>
        <?php $this->insert('@panel._sections', ['group' => 'options.site']) ?>
    </div>
</form>

<div class="row">
    <div class="col-md-1-1">
        <div class="checker"><span class="spinner"></span><span class="update-status" data-checking-text="<?= $this->escapeAttr($this->translate('panel.updates.status.checking')) ?>" data-installing-text="<?= $this->escapeAttr($this->translate('panel.updates.status.installing')) ?>"><?= $this->translate('panel.updates.status.checking') ?></span></div>
    </div>
</div>
<div class="row new-version mt-12" style="display: none;">
    <div class="col-md-1-1">
        <p><strong class="new-version-name">Formwork x.x.x</strong> <?= $this->translate('panel.updates.availableForInstall') ?></p>
        <div class="mb-8"><?= $this->translate('panel.updates.installPrompt') ?></div>
        <?php $this->insert('@panel._actions', ['group' => 'tools.updates.toolbar']) ?>
    </div>
</div>
<div class="row current-version mt-12" style="display: none;">
    <div class="col-md-1-1">
        <p><strong class="current-version-name">Formwork <?= $currentVersion ?></strong> <?= $this->translate('panel.updates.latestVersionAvailable') ?></p>
    </div>
</div>

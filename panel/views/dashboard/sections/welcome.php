<section class="section">
    <span class="h4"><?= $this->translate('panel.dashboard.welcome') ?></span>
</section>
<section class="section">
    <div class="section-header">
        <span class="caption"><?= $this->translate('panel.dashboard.quickActions') ?></span>
    </div>
    <?php $this->insert('@panel._actions', ['group' => 'dashboard.welcome.toolbar', 'itemClass' => 'mb-4']) ?>
</section>

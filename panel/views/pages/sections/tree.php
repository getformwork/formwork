<div class="flex flex-wrap">
    <div class="flex-grow-1 mr-4">
        <div class="form-input-wrap">
            <span class="form-input-icon"><?= $this->icon('search') ?></span>
            <input class="form-input page-search" id="pages.search" type="search" placeholder="<?= $this->translate('panel.pages.pages.search') ?>" aria-label="<?= $this->translate('panel.pages.pages.search') ?>">
        </div>
    </div>
    <div class="whitespace-nowrap">
        <?php $this->insert('@panel._actions', ['group' => 'pages.index.toolbar', 'itemClass' => 'mb-4']) ?>
    </div>
</div>
<?= $pagesTree ?>

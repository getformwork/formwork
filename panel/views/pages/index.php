<?php $this->layout('@panel.panel') ?>

<?php $this->define('heading') ?>
<div class="flex mr-auto overflow-hidden">
    <div class="min-w-0 flex">
        <div class="header-icon"><?= $this->icon('pages') ?></div>
        <div class="header-title mr-4"><?= $this->translate('panel.pages.pages') ?></div>
        <?php foreach ($parent->ancestors()->reverse()->with($parent) as $page) : ?>
            <div class="text-color-gray-medium mr-4">/</div>
            <?php if ($page->isSite()) : ?>
                <div class="header-icon"><?= $this->icon('globe') ?></div>
                <div class="header-title truncate mr-4"><a href="<?= $panel->uri('/pages/') ?>"><?= $this->translate('panel.options.site') ?></a></div>
            <?php else: ?>
                <div class="header-icon"><?= $this->icon($page->icon()) ?></div>
                <div class="header-title truncate mr-4"><a href="<?= $panel->uri('/pages/' . trim($page->route(), '/') . '/edit/') ?>"><?= $this->escape($page->title()) ?></a></div>
            <?php endif ?>
        <?php endforeach ?>
    </div>
</div>
<?php $this->end() ?>
<?php $this->insert('@panel._header', ['heading' => $this->block('heading'), 'actions' => 'pages.index.header']) ?>

<?php $this->insert('@panel._sections', ['group' => 'pages.index']) ?>

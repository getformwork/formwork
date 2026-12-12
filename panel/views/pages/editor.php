<?php $this->layout('@panel.panel') ?>

<?php $this->modals()->addMultiple(['changes', 'deletePage', 'duplicatePage']) ?>

<form method="post" data-form="page-editor-form" enctype="multipart/form-data">
    <input type="submit" <?= $this->attr(['hidden' => true, 'aria-hidden' => 'true', 'tabindex' => -1, 'data-command' => 'save', 'formaction' => $history?->isJustCreated() ? '?publish=false' : null]) ?>>
    <?php if ($currentLanguage) : ?>
        <input type="hidden" id="language" name="language" value="<?= $currentLanguage ?>">
    <?php endif ?>
    <?php $this->define('heading') ?>
    <div class="min-w-0 flex-grow-1">
        <div class="flex">
            <div class="header-icon">
                <?= $this->icon($page->icon()) ?>
                <?= $this->insert('@panel._pages.info', ['page' => $page]) ?>
            </div>
            <div class="header-title truncate">
                <?= $this->escape($page->title()) ?>
            </div>
        </div>
        <div class="flex">
            <div class="mr-2"><?= $this->insert('@panel._pages.status', ['page' => $page]) ?></div>
            <div class="page-route truncate"><?= $this->escape($page->canonicalRoute() ?? $page->route()) ?></div>
        </div>
    </div>
    <?php $this->end() ?>
    <?php $this->insert('@panel._header', ['heading' => $this->block('heading'), 'actions' => 'pages.editor.header', 'context' => ['page' => $page, 'previousPage' => $previousPage, 'nextPage' => $nextPage, 'currentLanguage' => $currentLanguage, 'history' => $history]]) ?>
    <?php $this->insert('@panel._sections', ['group' => 'pages.editor', 'context' => ['page' => $page, 'currentLanguage' => $currentLanguage, 'history' => $history]]) ?>
    <input type="hidden" name="csrf-token" value="<?= $csrfToken ?>">
    <?php if ($history !== null && !$history->items()->isEmpty()): ?>
        <div class="text-size-sm text-color-gray-medium"><?= $this->icon('clock-rotate-left') ?>
            <?= $this->translate(
                'panel.pages.history.event.' . $history->lastItem()->event()->value,
                '<a href="' . $panel->uri("/users/{$history->lastItem()->user()}/profile/") . '">' . $history->lastItem()->user() . '</a>',
                '<span title="' . $this->datetime($history->lastItem()->time()) . '">' . $this->timedistance($history->lastItem()->time()) . '</span>'
            ) ?>
        </div>
    <?php endif ?>
</form>

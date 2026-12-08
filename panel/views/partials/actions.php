<?php foreach ($panel->actions($group, $context ?? []) as $action) : ?>
    <?php $dropdownId = 'dropdown-' . str_replace('.', '-', $group) . "-{$action->id()}" . (isset($instance) ? "-{$instance}" : '') ?>
    <?php if ($action->type() === 'dropdown') : ?>
        <div class="<?= $this->classes(['dropdown', $itemClass ?? 'mb-0']) ?>">
            <button type="button" class="<?= $this->classes(['button', "button-{$action->variant()}", 'dropdown-button', 'caret' => !$action->iconOnly(), $action->class() ?? '']) ?>" <?= $this->attr(['title' => $action->label(), 'aria-label' => $action->label(), 'data-dropdown' => $dropdownId, 'disabled' => $action->disabled()]) ?>><?php $this->insert('@panel._actions.label', ['action' => $action]) ?></button>
            <div class="dropdown-menu" id="<?= $this->escapeAttr($dropdownId) ?>">
                <?php $this->insert('@panel._actions.items', ['actions' => $action->children()]) ?>
            </div>
        </div>
    <?php elseif ($action->type() === 'group') : ?>
        <div class="<?= $this->classes(['dropdown', $itemClass ?? 'mb-0']) ?>">
            <div class="button-group">
                <?php $this->insert('@panel._actions.button', ['action' => $action, 'itemClass' => null]) ?>
                <?php if (!($action->children()?->isEmpty() ?? true)) : ?>
                    <button type="button" class="<?= $this->classes(['button', "button-{$action->variant()}", 'dropdown-button', 'caret']) ?>" <?= $this->attr(['title' => $this->translate('panel.dropdown.moreOptions'), 'aria-label' => $this->translate('panel.dropdown.moreOptions'), 'data-dropdown' => $dropdownId]) ?>></button>
                <?php endif ?>
            </div>
            <?php if (!($action->children()?->isEmpty() ?? true)) : ?>
                <div class="dropdown-menu" id="<?= $this->escapeAttr($dropdownId) ?>">
                    <?php $this->insert('@panel._actions.items', ['actions' => $action->children()]) ?>
                </div>
            <?php endif ?>
        </div>
    <?php elseif ($action->type() !== 'separator') : ?>
        <?php $this->insert('@panel._actions.button', ['action' => $action, 'itemClass' => $itemClass ?? null]) ?>
    <?php endif ?>
<?php endforeach ?>

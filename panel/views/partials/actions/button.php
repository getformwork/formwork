<?php if ($action->type() === 'link') : ?>
    <a class="<?= $this->classes(['button', "button-{$action->variant()}", 'disabled' => $action->disabled(), $action->class() ?? '', $itemClass ?? '']) ?>" role="button" <?= $this->attr(['href' => $action->disabled() ? null : $action->uri(), 'target' => $action->target()]) ?> <?php $this->insert('@panel._actions.attributes', ['action' => $action]) ?>><?php $this->insert('@panel._actions.label', ['action' => $action]) ?></a>
<?php else : ?>
    <button type="<?= $action->submit() ? 'submit' : 'button' ?>" class="<?= $this->classes(['button', "button-{$action->variant()}", $action->class() ?? '', $itemClass ?? '']) ?>" <?= $this->attr(['formaction' => $action->formAction(), 'formtarget' => $action->submit() ? $action->target() : null, 'disabled' => $action->disabled()]) ?> <?php $this->insert('@panel._actions.attributes', ['action' => $action]) ?>><?php $this->insert('@panel._actions.label', ['action' => $action]) ?></button>
<?php endif ?>

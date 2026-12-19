<?php foreach ($actions as $item) : ?>
    <?php if ($item->type() === 'separator') : ?>
        <hr class="dropdown-separator">
    <?php elseif ($item->type() === 'link') : ?>
        <a class="<?= $this->classes(['dropdown-item', $item->class() ?? '']) ?>" <?= $this->attr(['href' => $item->disabled() ? null : $item->uri(), 'target' => $item->target(), 'aria-disabled' => $item->disabled() ? 'true' : null]) ?> <?php $this->insert('@panel._actions.attributes', ['action' => $item]) ?>><?php $this->insert('@panel._actions.label', ['action' => $item]) ?></a>
    <?php else : ?>
        <button type="<?= $item->submit() ? 'submit' : 'button' ?>" class="<?= $this->classes(['dropdown-item', $item->class() ?? '']) ?>" <?= $this->attr(['formaction' => $item->formAction(), 'formtarget' => $item->submit() ? $item->target() : null, 'disabled' => $item->disabled()]) ?> <?php $this->insert('@panel._actions.attributes', ['action' => $item]) ?>><?php $this->insert('@panel._actions.label', ['action' => $item]) ?></button>
    <?php endif ?>
<?php endforeach ?>

<?= $this->attr([
    ...($action->iconOnly() ? ['title' => $action->label(), 'aria-label' => $action->label()] : []),
    'data-modal'        => $action->modal(),
    'data-modal-action' => $action->modalAction(),
    'data-command'      => $action->command(),
    ...array_combine(array_map(fn(string $key) => "data-{$key}", array_keys($action->data())), $action->data()),
]) ?>

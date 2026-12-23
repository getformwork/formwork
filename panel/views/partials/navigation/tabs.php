<div class="tabs">
    <?php foreach ($items->available(fn(string $permission) => $panel->user()->permissions()->has($permission)) as $item) : ?>
        <a class="<?= $this->classes(['tabs-tab', 'active' => $item->id() === $current]) ?>" href="<?= $panel->uri($item->uri()) ?>">
            <?php if ($item->icon()) : ?>
                <?= $this->icon($item->icon()) ?>
            <?php endif ?>
            <?= $this->escape($item->label()) ?>
            <?php if ($item->badge()) : ?>
                <span class="badge"><?= $item->badge() ?></span>
            <?php endif ?>
        </a>
    <?php endforeach ?>
</div>

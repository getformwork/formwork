<?php foreach ($items->available(fn(string $permission) => $panel->user()->permissions()->has($permission)) as $item) : ?>
    <li class="<?= $this->classes(['active' => $location === $item->id()]) ?>">
        <a href="<?= $panel->uri($item->uri()) ?>">
            <?php if ($item->icon()) : ?>
                <?= $this->icon($item->icon()) ?>
            <?php endif ?>
            <?= $this->escape($item->label()) ?>
            <?php if ($item->badge()) : ?>
                <span class="badge"><?= $item->badge() ?></span>
            <?php endif ?>
        </a>
    </li>
<?php endforeach ?>

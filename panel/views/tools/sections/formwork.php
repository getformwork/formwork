<div class="row text-align-center">
    <?php foreach ($formwork as $key => $value) : ?>
        <div class="col-sm">
            <div class="text-size-xl text-bold"><?= $this->escape((string) $value) ?></div>
            <span class="text-size-sm"><?= $this->escape($key) ?></span>
        </div>
    <?php endforeach ?>
</div>

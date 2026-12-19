<?php foreach ($warnings as $warning) : ?>
    <section class="section flex">
        <div class="text-color-warning mr-6"><?= $this->icon('exclamation-triangle') ?></div>
        <?= $this->markdown($warning) ?>
    </section>
<?php endforeach ?>

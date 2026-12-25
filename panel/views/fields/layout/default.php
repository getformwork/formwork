<section class="section">
    <?php foreach ($fields as $field) : ?>
        <?php if ($field->isVisible()) : ?>
            <?php $this->insert($field->view(), ['field' => $field]) ?>
        <?php endif ?>
    <?php endforeach ?>
</section>
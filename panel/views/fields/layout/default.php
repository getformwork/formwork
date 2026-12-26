<section class="section">
    <?php foreach ($fields as $field) : ?>
        <?php if ($field->isVisible()) : ?>
            <?php $this->insert($this->fieldView($field), ['field' => $field]) ?>
        <?php endif ?>
    <?php endforeach ?>
</section>
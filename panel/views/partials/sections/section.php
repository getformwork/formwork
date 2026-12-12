<?php if (!$section->wrap()) : ?>
    <?php $this->insert($section->view(), $section->vars()) ?>
<?php else : ?>
    <section <?= $this->attr(['class' => $this->classes(['section', 'collapsible' => $section->collapsible(), 'collapsed' => $section->collapsed(), $section->class() ?? '']), 'id' => "section-{$section->id()}", ...$section->attributes()]) ?>>
        <?php if ($section->title() !== null) : ?>
            <div class="section-header">
                <?php if ($section->collapsible()) : ?>
                    <button type="button" class="button section-toggle mr-2" title="<?= $this->translate('panel.sections.toggle') ?>" aria-label="<?= $this->translate('panel.sections.toggle') ?>"><?= $this->icon('chevron-up') ?></button>
                <?php endif ?>
                <span class="caption"><?= $this->escape($section->title()) ?></span>
            </div>
            <div class="section-content">
                <?php $this->insert($section->view(), $section->vars()) ?>
            </div>
        <?php else : ?>
            <?php $this->insert($section->view(), $section->vars()) ?>
        <?php endif ?>
    </section>
<?php endif ?>

<?php $rows = [] ?>
<?php foreach ($panel->sections($group, $context ?? []) as $section) : ?>
    <?php if ($section->width() === '1-1' || !is_array(end($rows))) : ?>
        <?php $rows[] = $section->width() === '1-1' ? $section : [] ?>
    <?php endif ?>
    <?php if ($section->width() !== '1-1') : ?>
        <?php $rows[array_key_last($rows)][] = $section ?>
    <?php endif ?>
<?php endforeach ?>
<?php foreach ($rows as $row) : ?>
    <?php if (is_array($row)) : ?>
        <div class="row">
            <?php foreach ($row as $section) : ?>
                <div class="col-md-<?= $this->escapeAttr($section->width()) ?>">
                    <?php $this->insert('@panel._sections.section', ['section' => $section]) ?>
                </div>
            <?php endforeach ?>
        </div>
    <?php else : ?>
        <?php $this->insert('@panel._sections.section', ['section' => $row]) ?>
    <?php endif ?>
<?php endforeach ?>

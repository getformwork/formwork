<?php $this->layout('@panel.fields.field') ?>
<div class="form-input-wrap">
    <fieldset <?= $this->attr([
                    'class'            => $this->classes(['form-togglegroup', 'is-invalid' => ($field->isValidated() && !$field->isValid()), $field->get('class')]),
                    'id'               => $field->name(),
                    'aria-describedby' => $field->has('description') ? "{$field->name()}-description" : null,
                    'name'             => $field->formName(),
                    'disabled'         => $field->isDisabled(),
                    'hidden'           => $field->isHidden(),
                ]) ?>>
        <?php foreach ($field->options() as $value => $option) : ?>
            <?php $label = $option['label'] ?? $option ?>
            <?php $iconOnly = isset($option['icon']) && !$field->is('showLabels', true) ?>
            <label class="form-label">
                <input <?= $this->attr([
                            'class'      => 'form-input',
                            'type'       => 'radio',
                            'name'       => $field->formName(),
                            'value'      => $value,
                            'checked'    => $value == $field->value(),
                            'aria-label' => $iconOnly ? $label : null,
                            'autofocus'  => $field->hasAutofocus() && $value == ($field->isEmpty() ? array_key_first($field->options()) : $field->value()),
                        ]) ?>>
                <?php if ($iconOnly) : ?>
                    <span <?= $this->attr(['title' => $label]) ?>><?= $this->icon($option['icon']) ?></span>
                <?php else : ?>
                    <span><?php if (isset($option['icon'])) : ?><span class="mr-3"><?= $this->icon($option['icon']) ?></span><?php endif ?><?= $this->escape($label) ?></span>
                <?php endif ?>
            </label>
        <?php endforeach ?>
    </fieldset>
</div>

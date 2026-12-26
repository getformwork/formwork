<?php

use Formwork\App;
use Formwork\Fields\Field;
use Formwork\Panel\Panel;

return function (App $app, Panel $panel) {
    return [
        'fieldView' => fn(Field $field) => $field->view() ?? "@panel.fields.{$field->type()}",

        'modals' => $panel->modals(...),

        'icon' => fn(string $icon) => $app->assets()->get("@panel/icons/svg/{$icon}.svg")->content(),
    ];
};

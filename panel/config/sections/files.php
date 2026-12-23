<?php

use Formwork\Files\File;
use Formwork\Images\Image;
use Formwork\Translations\Translation;

return fn(Translation $translation) => [
    'files.index' => [
        'files' => [
            'view' => '@panel.files.sections.files',
        ],
    ],

    'files.edit' => [
        'preview' => [
            'title'   => $translation->translate('panel.files.preview'),
            'view'    => '@panel.files.sections.preview',
            'visible' => fn(File $file) => in_array($file->type(), ['image', 'video', 'audio', 'pdf'], true),
        ],
        'info' => [
            'title' => $translation->translate('panel.files.info'),
            'view'  => '@panel.files.sections.info',
        ],
        'position' => [
            'title'       => $translation->translate('panel.files.position'),
            'view'        => '@panel.files.sections.position',
            'collapsible' => true,
            'visible'     => fn(File $file) => $file instanceof Image && $file->hasExifData() && $file->getExifData()?->hasPositionData(),
        ],
        'exif' => [
            'title'       => $translation->translate('panel.files.exif'),
            'view'        => '@panel.files.sections.exif',
            'collapsible' => true,
            'collapsed'   => true,
            'visible'     => fn(File $file) => $file instanceof Image && $file->hasExifData(),
        ],
        'fields' => [
            'view'    => '@panel.fields',
            'wrap'    => false,
            'visible' => fn(File $file) => !$file->fields()->isEmpty(),
            'vars'    => fn(File $file) => ['fields' => $file->fields()],
        ],
    ],
];

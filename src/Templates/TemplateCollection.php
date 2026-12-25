<?php

namespace Formwork\Templates;

use Formwork\Collections\AbstractCollection;

/**
 * @extends AbstractCollection<Template>
 */
class TemplateCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = Template::class;
}

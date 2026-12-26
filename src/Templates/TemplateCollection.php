<?php

namespace Formwork\Templates;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Collection of templates by name
 *
 * @extends AbstractCollection<Template>
 */
#[Collection(dataType: Template::class, associative: true)]
class TemplateCollection extends AbstractCollection {}

<?php

namespace Formwork\Templates;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups templates by name
 *
 * @extends AbstractCollection<Template>
 */
#[Collection(dataType: Template::class, associative: true)]
class TemplateCollection extends AbstractCollection {}

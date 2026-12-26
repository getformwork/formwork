<?php

namespace Formwork\Plugins;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups plugins by name
 *
 * @extends AbstractCollection<Plugin>
 *
 * @since 2.3.0
 */
#[Collection(dataType: Plugin::class, associative: true)]
class PluginCollection extends AbstractCollection {}

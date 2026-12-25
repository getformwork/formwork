<?php

namespace Formwork\Tests\Unit\Fields\Fixtures;

use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Translations\Translations;

/**
 * Field requiring a service and counting its instances
 */
final class CountedFieldFixture extends Field
{
    public static int $instances = 0;

    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        public readonly Translations $service,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
        self::$instances++;
    }

    protected function defaults(): array
    {
        return [...parent::defaults(), 'default' => 'Counted', 'translate' => ['label']];
    }
}

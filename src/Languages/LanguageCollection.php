<?php

namespace Formwork\Languages;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Utils\Arr;

/**
 * Groups the languages available on the site
 *
 * @extends AbstractCollection<Language>
 */
#[Collection(dataType: Language::class, associative: true)]
class LanguageCollection extends AbstractCollection
{
    /**
     * @param array<string, string> $data
     */
    public function __construct(array $data)
    {
        parent::__construct(Arr::fromEntries(Arr::map($data, fn(string $code) => [$code, new Language($code)])));
    }
}

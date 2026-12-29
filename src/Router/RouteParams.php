<?php

namespace Formwork\Router;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataGetter;

/**
 * Holds the parameters extracted from the route that matched
 */
class RouteParams implements Arrayable
{
    use DataArrayable;
    use DataGetter;

    /**
     * @param array<string, string> $data
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }
}

<?php

namespace Formwork\Router;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataGetter;

/**
 * Values of the parameters of the current route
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

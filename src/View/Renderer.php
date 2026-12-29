<?php

namespace Formwork\View;

use Closure;
use Formwork\Utils\StaticClass;

/**
 * Loads PHP files with the given variables and context
 */
final class Renderer
{
    use StaticClass;

    /**
     * Load a script passing variables and binding it to the given instance and context
     *
     * @param array<string, mixed>       $vars
     * @param 'static'|class-string|null $context
     */
    public static function load(string $filename, array $vars, object $instance, ?string $context = null): mixed
    {
        $closure = self::getClosure($instance, $context);
        return $closure($filename, $vars);
    }

    /**
     * Get the rendering closure bound to the given instance and context
     *
     * @param 'static'|class-string|null $context
     */
    private static function getClosure(object $instance, ?string $context = null): Closure
    {
        return Closure::bind(function (string $_filename, array $_vars) {
            // Unset internal variables to avoid hijacking by extracted variables
            unset($_vars['_filename'], $_vars['_vars']);

            extract($_vars);
            return include $_filename;
        }, $instance, $context);
    }
}

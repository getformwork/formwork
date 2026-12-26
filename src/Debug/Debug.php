<?php

namespace Formwork\Debug;

use Closure;
use Formwork\Utils\StaticClass;
use Formwork\Utils\Str;
use ReflectionFunction;
use ReflectionReference;
use UnexpectedValueException;
use UnitEnum;

/**
 * Dumps values in a readable format to help debugging
 */
final class Debug
{
    use StaticClass;

    /**
     * Number of spaces for each indentation level
     */
    private const int INDENT_SPACES = 2;

    /**
     * Maximum number of stack frames to include in the backtrace to get context
     * (adjust according to the maximum nesting depth of the call to `getContext()`)
     */
    private const int BACKTRACE_LIMIT = 3;

    /**
     * CSS styles for debug output
     */
    private static string $css = <<<'CSS'
        .__formwork-dump {
            position: relative;
            z-index: 10000;
            margin: 8px;
            padding: 12px 8px;
            border-radius: 4px;
            background-color: #f0f0f0;
            color: #333;
            font-family: SFMono-Regular, "SF Mono", "Cascadia Mono", "Liberation Mono", Menlo, Consolas, monospace;
            font-size: 13px;
            overflow-x: auto;
        }

        .__formwork-dump-item + .__formwork-dump-item {
            border-top: 1px dashed #ccc;
            margin-top: 8px;
            padding-top: 8px;
        }

        .color-scheme-dark .__formwork-dump {
            background-color: #333;
            color: #f0f0f0;
        }

        .__formwork-dump .__type-bool {
            color: #9253ac;
        }

        .color-scheme-dark .__formwork-dump .__type-bool {
            color: #d48cf2;
        }

        .__formwork-dump .__type-number {
            color: #9253ac;
        }

        .color-scheme-dark .__formwork-dump .__type-number {
            color: #d48cf2;
        }

        .__formwork-dump .__type-string {
            color: #b35e14;
        }

        .color-scheme-dark .__formwork-dump .__type-string {
            color: #ea9143;
        }

        .__formwork-dump .__type-null {
            color: #9253ac;
        }

        .color-scheme-dark .__formwork-dump .__type-null {
            color: #d48cf2;
        }

        .__formwork-dump .__note,
        .__formwork-dump .__ref {
            color: #777;
            cursor: default;
            font-size: 0.875em;
        }

        .color-scheme-dark .__formwork-dump .__note,
        .color-scheme-dark .__formwork-dump .__ref {
            color: #aaa;
        }

        .__formwork-dump .__visibility {
            display: inline-block;
            padding: 1px 4px;
            border-radius: 4px;
            margin-right: 4px;
            color: #777;
            cursor: default;
            font-size: 0.75em;
        }

        .__formwork-dump .__visibility-public {
            background-color: #cfe4f7;
        }

        .__formwork-dump .__visibility-protected {
            background-color: #f7e7cf;
        }

        .__formwork-dump .__visibility-private {
            background-color: #f1cff7;
        }

        .__formwork-dump .__type-name,
        .__formwork-dump .__type-array {
            color: #047d65;
        }

        .color-scheme-dark .__formwork-dump .__type-name,
        .color-scheme-dark .__formwork-dump .__type-array {
            color: #07dfb3;
        }

        .__formwork-dump .__type-property {
            color: #1d75b3;
        }

        .color-scheme-dark .__formwork-dump .__type-property {
            color: #40abf7;
        }

        .__formwork-dump .__type-keyword {
            color: #dd4a68;
        }

        .color-scheme-dark .__formwork-dump .__type-keyword {
            color: #ff7a93;
        }

        .__formwork-dump .__ref:target {
            background-color: #ff0;
        }

        .color-scheme-dark .__formwork-dump .__ref:target {
            background-color: #925e0a;
        }

        .__formwork-dump .__ref a,
        .__formwork-dump .__ref a:hover {
            color: #1d75b3;
        }

        .color-scheme-dark .__formwork-dump .__ref a,
        .color-scheme-dark .__formwork-dump .__ref a:hover {
            color: #40abf7;
        }

        .__formwork-dump-collapsed {
            display: none;
        }

        .__formwork-dump-toggle {
            color: #777;
            cursor: default;
            vertical-align: 1px;
        }
        CSS;

    /**
     * JavaScript for debug output
     */
    private static string $js = <<<'JS'
        function __formwork_dump_toggle(self, recursive = true) {
            const ref = document.getElementById(self.dataset.target);
            self.innerHTML = ref.classList.toggle("__formwork-dump-collapsed") ? "▼" : "▲";

            if (recursive && window.event.shiftKey) {
                const refs = ref.querySelectorAll(".__formwork-dump-toggle");
                for (const ref of refs) {
                    if (ref !== self) {
                        __formwork_dump_toggle(ref, false);
                    }
                }
            }
        }

        function __formwork_dump_goto(target) {
            if (!target) {
                return;
            }

            const targetElement = document.getElementById(target);

            let containerElement = targetElement;
            while ((containerElement = containerElement.closest("div.__formwork-dump-collapsed"))) {
                __formwork_dump_toggle(document.querySelector(`.__formwork-dump-toggle[data-target="${containerElement.id}"]`));
            }

            targetElement.scrollIntoView();
        }

        window.addEventListener("hashchange", () => {
            const target = window.location.hash.slice(1);
            __formwork_dump_goto(target);
        });
        JS;

    /**
     * References to objects to avoid infinite recursion
     *
     * @var array<int>
     */
    private static array $refs = [];

    /**
     * References of the arrays being dumped
     *
     * @var list<string>
     */
    private static array $arrayRefs = [];

    /**
     * Counter for unique IDs
     */
    private static int $counter = 0;

    /**
     * Whether CSS styles have been dumped
     */
    private static bool $stylesDumped = false;

    /**
     * Dump data
     *
     * @throws UnexpectedValueException If an unexpected value type is encountered during debugging
     */
    public static function dump(mixed ...$data): void
    {
        // Dump data only if the client explicitly accepts HTML
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '*/*', 'text/html')) {
            return;
        }
        if (!headers_sent()) {
            ob_start();
        }
        if (!self::$stylesDumped) {
            echo '<style>' . self::$css . '</style>', '<script>' . self::$js . '</script>';
            self::$stylesDumped = true;
        }
        echo '<pre class="__formwork-dump">';
        if ($info = self::getContext()) {
            echo sprintf(
                '<div class="__formwork-dump-item"><span class="__type-name" title="%s">%s</span>, line <span class="__type-number">%d</span></div>',
                $info['file'],
                basename($info['file']),
                $info['line'],
            );
        }
        foreach ($data as $d) {
            echo sprintf('<div class="__formwork-dump-item">%s</div>', self::outputData($d));
        }
        echo '</pre>';
        echo '<script>__formwork_dump_goto(window.location.hash.slice(1))</script>';
    }

    /**
     * Dump data and exit
     *
     * @throws UnexpectedValueException If an unexpected value type is encountered during debugging
     */
    public static function dd(mixed ...$data): never
    {
        self::dump(...$data);
        exit;
    }

    /**
     * Dump data to a string
     *
     * @param bool $dumpStylesIfNeeded Whether to output the styles, if they have not been already
     *
     * @throws UnexpectedValueException If an unexpected value type is encountered during debugging
     */
    public static function dumpToString(mixed $data, bool $dumpStylesIfNeeded = false): string
    {
        if ($dumpStylesIfNeeded && !self::$stylesDumped) {
            echo '<style>' . self::$css . '</style>', '<script>' . self::$js . '</script>';
            self::$stylesDumped = true;
        }

        // References are only meaningful within a single dump
        self::$refs = [];

        return sprintf('<pre class="__formwork-dump">%s</pre>', self::outputData($data));
    }

    /**
     * Output data
     *
     * @throws UnexpectedValueException If an unexpected value type is encountered during debugging
     */
    private static function outputData(mixed $data, int $indent = 0): string
    {
        switch (gettype($data)) {
            case 'boolean':
                return '<span class="__type-bool">' . ($data ? 'true' : 'false') . '</span>';

            case 'double':
            case 'integer':
                return '<span class="__type-number">' . (is_float($data) && is_nan($data) ? 'NAN' : $data) . '</span>';

            case 'string':
                $binary = !mb_check_encoding($data, 'UTF-8');
                $multiline = (bool) preg_match('/\n|\r/', $data);

                $data = Str::escape($data);

                if ($multiline && ($lines = preg_split('/^|[\r\n]+/', $data))) {
                    return '<span class="__type-string">' . ($binary ? 'b' : '') . '"""' . implode("\n" . str_repeat(' ', $indent + self::INDENT_SPACES), $lines) . "\n" . str_repeat(' ', $indent) . '"""</span>';
                }
                return '<span class="__type-string">' . ($binary ? 'b' : '') . '"' . $data . '"</span>';

            case 'NULL':
                return '<span class="__type-null">null</span>';

            case 'array':
                if ($data === []) {
                    return sprintf("<span class=\"__type-array\">array</span>(<span class=\"__note\">0</span>) [\n%s]</span>", str_repeat(' ', $indent));
                }

                $parts = [];
                $associative = !array_is_list($data);

                foreach ($data as $key => $value) {
                    // Guard against `$a['self'] = &$a`
                    $referenceId = ReflectionReference::fromArrayElement($data, $key)?->getId();

                    if ($referenceId !== null && in_array($referenceId, self::$arrayRefs, true)) {
                        $output = '<span class="__note">*RECURSION*</span>';
                    } else {
                        if ($referenceId !== null) {
                            self::$arrayRefs[] = $referenceId;
                        }
                        try {
                            $output = self::outputData($value, $indent + self::INDENT_SPACES);
                        } finally {
                            if ($referenceId !== null) {
                                array_pop(self::$arrayRefs);
                            }
                        }
                    }

                    $parts[] = str_repeat(' ', $indent + self::INDENT_SPACES)
                        . ($associative ? self::outputData($key) . ' => ' : '')
                        . ($referenceId !== null ? '<span class="__note" title="Reference">&</span>' : '')
                        . $output
                        . ',';
                }

                return sprintf("<span class=\"__type-array\">array</span>(<span class=\"__note\">%d</span>) [<span class=\"__formwork-dump-toggle\" onclick=\"__formwork_dump_toggle(this)\" data-target=\"__formwork-dump-id-%2\$d\">▼</span>\n<div class=\"__formwork-dump-collapsed\" id=\"__formwork-dump-id-%d\">%s</div>%s]", count($data), ++self::$counter, implode("\n", $parts), str_repeat(' ', $indent));

            case 'object':
                if ($data instanceof UnitEnum) {
                    return sprintf('<span class="__type-name">%s</span>::<span class="__type-name">%s</span>', $data::class, $data->name);
                }

                $id = spl_object_id($data);

                $class = $data::class;
                $parts = [];

                // Objects already dumped are referenced instead of being dumped again
                if (in_array($id, self::$refs, true)) {
                    return sprintf('<span class="__type-name">%s</span>(<span class="__note">#%d</span>) { <span class="__ref"><a href="#__formwork-dump-ref-%2$d" title="Go to reference">...</a></span> }</span>', Str::escape($class), $id);
                }

                self::$refs[] = $id;

                if ($data instanceof Closure) {
                    $reflectionFunction = new ReflectionFunction($data);

                    $parameters = [];

                    $typeFormatter = fn(string $type) => preg_replace_callback('/\??([^|&]+)/', fn(array $matches) => match ($matches[1]) {
                        'bool', 'true', 'false', 'int', 'float', 'string', 'null', 'array', 'mixed', 'void', 'never', 'callable', 'iterable', 'resource' => sprintf('<span class="__type-keyword">%s</span>', $matches[0]),
                        default                                                                                                                          => sprintf('<span class="__type-name">%s</span>', $matches[0]),
                    }, $type);

                    foreach ($reflectionFunction->getParameters() as $reflectionParameter) {
                        $type = $reflectionParameter->getType();
                        $parameters[] = $type
                            ? sprintf('%s %s%s<span class="__type-property">$%s</span>', $typeFormatter((string) $type), $reflectionParameter->isVariadic() ? '...' : '', $reflectionParameter->isPassedByReference() ? '&' : '', $reflectionParameter->getName())
                            : sprintf('%s%s<span class="__type-property">$%s</span>', $reflectionParameter->isVariadic() ? '...' : '', $reflectionParameter->isPassedByReference() ? '&' : '', $reflectionParameter->getName());
                    }

                    $returnType = $reflectionFunction->getReturnType();

                    $signature = $returnType
                        ? sprintf('<span class="__type-name">Closure</span>(%s): %s', implode(', ', $parameters), $typeFormatter((string) $returnType))
                        : sprintf('<span class="__type-name">Closure</span>(%s)', implode(', ', $parameters));

                    $meta = [
                        'file'  => $reflectionFunction->getFileName(),
                        'line'  => $reflectionFunction->getStartLine(),
                        'scope' => $reflectionFunction->isStatic() ? null : $reflectionFunction->getClosureScopeClass()?->getName(),
                        'class' => $reflectionFunction->isStatic() ? null : $reflectionFunction->getClosureCalledClass()?->getName(),
                        'this'  => $reflectionFunction->getClosureThis(),
                    ];

                    foreach ($meta as $property => $value) {
                        if ($value === null || $value === false) {
                            continue;
                        }
                        $parts[] = str_repeat(' ', $indent + self::INDENT_SPACES)
                            . '<span class="__type-property">' . $property . '</span>' . ': '
                            . self::outputData($value, $indent + self::INDENT_SPACES);
                    }

                    if ($parts === []) {
                        return sprintf(
                            "%s (<span class=\"__ref\" id=\"__formwork-dump-ref-%d\">#%2\$d</span>) {\n%s}",
                            $signature,
                            $id,
                            str_repeat(' ', $indent),
                        );
                    }

                    return sprintf(
                        "%s (<span class=\"__ref\" id=\"__formwork-dump-ref-%d\">#%2\$d</span>) {<span class=\"__formwork-dump-toggle\" onclick=\"__formwork_dump_toggle(this)\" data-target=\"__formwork-dump-id-%3\$d\">▼</span>\n<div class=\"__formwork-dump-collapsed\" id=\"__formwork-dump-id-%d\">%s</div>%s}",
                        $signature,
                        $id,
                        ++self::$counter,
                        implode("\n", $parts),
                        str_repeat(' ', $indent),
                    );
                }

                foreach ((array) $data as $property => $value) {
                    if (str_starts_with($property, "\0*\0")) {
                        $property = '<span class="__visibility __visibility-protected" title="Protected property">protected</span><span class="__type-property">' . Str::escape(substr($property, 3)) . '</span>';
                    } elseif (str_starts_with($property, "\0{$class}\0")) {
                        $property = '<span class="__visibility __visibility-private" title="Private property">private</span><span class="__type-property">' . Str::escape(substr($property, strlen("\0{$class}\0"))) . '</span>';
                    } else {
                        $property = '<span class="__visibility __visibility-public" title="Public property">public</span><span class="__type-property">' . Str::escape($property) . '</span>';
                    }

                    $parts[] = str_repeat(' ', $indent + self::INDENT_SPACES)
                        . $property . ': '
                        . self::outputData($value, $indent + self::INDENT_SPACES);
                }

                if ($parts === []) {
                    return sprintf(
                        "<span class=\"__type-name\">%s</span>(<span class=\"__ref\" id=\"__formwork-dump-ref-%d\">#%2\$d</span>) {\n%s}",
                        Str::escape($class),
                        $id,
                        str_repeat(' ', $indent),
                    );
                }

                return sprintf(
                    "<span class=\"__type-name\">%s</span>(<span class=\"__ref\" id=\"__formwork-dump-ref-%d\">#%2\$d</span>) {<span class=\"__formwork-dump-toggle\" onclick=\"__formwork_dump_toggle(this)\" data-target=\"__formwork-dump-id-%3\$d\">▼</span>\n<div class=\"__formwork-dump-collapsed\" id=\"__formwork-dump-id-%d\">%s</div>%s}",
                    Str::escape($class),
                    $id,
                    ++self::$counter,
                    implode("\n", $parts),
                    str_repeat(' ', $indent),
                );

            case 'resource':
            case 'resource (closed)':
                return sprintf('<span class="__type-name">resource</span>(<span class="__type-name">%s</span> <span class="__note">#%d</span>)', get_resource_type($data), get_resource_id($data));
        }

        throw new UnexpectedValueException('Unexpected value for debug');
    }

    /**
     * @return ?array{file: string, line: int}
     */
    private static function getContext(): ?array
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::BACKTRACE_LIMIT);
        foreach ($backtrace as $frame) {
            if (isset($frame['file'], $frame['line']) && $frame['file'] !== __FILE__) {
                return ['file' => $frame['file'], 'line' => $frame['line']];
            }
        }
        return null;
    }
}

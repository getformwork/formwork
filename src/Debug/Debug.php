<?php

namespace Formwork\Debug;

use Closure;
use Error;
use ErrorException;
use Formwork\Utils\StaticClass;
use Formwork\Utils\Str;
use ReflectionFunction;
use ReflectionReference;
use Throwable;
use UnexpectedValueException;
use UnitEnum;

/**
 * Dumps values and traces errors to help debugging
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
     * Get the trace of a throwable, beginning with the line where it was thrown
     *
     * @since 3.0.0
     *
     * @return array<array{file?: string, line?: int, function?: string, class?: string, object?: object, type?: string, args?: list<mixed>}>
     */
    public static function trace(Throwable $throwable): array
    {
        $trace = $throwable->getTrace();

        $file = $throwable->getFile();
        $line = $throwable->getLine();

        if ($throwable instanceof Error || $throwable instanceof ErrorException) {
            // Skip the error handler which converted the error to an exception
            if ($throwable instanceof ErrorException && ($trace[0]['function'] ?? null) === 'handleError') {
                array_shift($trace);
            }

            if (isset($trace[0], $trace[0]['file'], $trace[0]['line']) && $trace[0]['file'] === $file && $trace[0]['line'] === $line) {
                return $trace;
            }
        }

        array_unshift($trace, [
            'file' => $file,
            'line' => $line,
        ]);

        return $trace;
    }

    /**
     * Output data
     *
     * @throws UnexpectedValueException If an unexpected value type is encountered during debugging
     */
    private static function outputData(mixed $data, int $indent = 0): string
    {
        return match (gettype($data)) {
            'boolean'                       => '<span class="__type-bool">' . ($data ? 'true' : 'false') . '</span>',
            'double', 'integer'             => '<span class="__type-number">' . (is_float($data) && is_nan($data) ? 'NAN' : $data) . '</span>',
            'string'                        => self::outputString($data, $indent),
            'NULL'                          => '<span class="__type-null">null</span>',
            'array'                         => self::outputArray($data, $indent),
            'object'                        => self::outputObject($data, $indent),
            'resource', 'resource (closed)' => sprintf('<span class="__type-name">resource</span>(<span class="__type-name">%s</span> <span class="__note">#%d</span>)', get_resource_type($data), get_resource_id($data)),
            default                         => throw new UnexpectedValueException('Unexpected value for debug'),
        };
    }

    /**
     * Output a string, on multiple lines if it has line breaks
     */
    private static function outputString(string $data, int $indent): string
    {
        $prefix = mb_check_encoding($data, 'UTF-8') ? '' : 'b';
        $multiline = (bool) preg_match('/\n|\r/', $data);

        $data = Str::escape($data);

        if ($multiline && ($lines = preg_split('/^|[\r\n]+/', $data))) {
            return '<span class="__type-string">' . $prefix . '"""' . implode("\n" . str_repeat(' ', $indent + self::INDENT_SPACES), $lines) . "\n" . str_repeat(' ', $indent) . '"""</span>';
        }

        return '<span class="__type-string">' . $prefix . '"' . $data . '"</span>';
    }

    /**
     * Output an array with its items
     *
     * @param array<mixed> $data
     */
    private static function outputArray(array $data, int $indent): string
    {
        if ($data === []) {
            return sprintf("<span class=\"__type-array\">array</span>(<span class=\"__note\">0</span>) [\n%s]</span>", str_repeat(' ', $indent));
        }

        $parts = [];
        $associative = !array_is_list($data);

        foreach ($data as $key => $value) {
            // Guard against `$a['self'] = &$a`
            $referenceId = ReflectionReference::fromArrayElement($data, $key)?->getId();

            $parts[] = str_repeat(' ', $indent + self::INDENT_SPACES)
                . ($associative ? self::outputData($key) . ' => ' : '')
                . ($referenceId !== null ? '<span class="__note" title="Reference">&</span>' : '')
                . self::outputArrayItem($value, $referenceId, $indent + self::INDENT_SPACES)
                . ',';
        }

        return sprintf('<span class="__type-array">array</span>(<span class="__note">%d</span>) [%s%s]', count($data), self::outputCollapsed($parts), str_repeat(' ', $indent));
    }

    /**
     * Output the value of an array item, unless it is a reference to an array which contains it
     */
    private static function outputArrayItem(mixed $value, ?string $referenceId, int $indent): string
    {
        if ($referenceId === null) {
            return self::outputData($value, $indent);
        }

        if (in_array($referenceId, self::$arrayRefs, true)) {
            return '<span class="__note">*RECURSION*</span>';
        }

        self::$arrayRefs[] = $referenceId;

        try {
            return self::outputData($value, $indent);
        } finally {
            array_pop(self::$arrayRefs);
        }
    }

    /**
     * Output an object, or a link to it if it has been already dumped
     */
    private static function outputObject(object $data, int $indent): string
    {
        if ($data instanceof UnitEnum) {
            return sprintf('<span class="__type-name">%s</span>::<span class="__type-name">%s</span>', $data::class, $data->name);
        }

        $id = spl_object_id($data);

        // Objects already dumped are referenced instead of being dumped again
        if (in_array($id, self::$refs, true)) {
            return sprintf('<span class="__type-name">%s</span>(<span class="__note">#%d</span>) { <span class="__ref"><a href="#__formwork-dump-ref-%2$d" title="Go to reference">...</a></span> }</span>', Str::escape($data::class), $id);
        }

        self::$refs[] = $id;

        if ($data instanceof Closure) {
            $reflectionFunction = new ReflectionFunction($data);
            $name = self::outputClosureSignature($reflectionFunction) . ' ';
            $properties = self::closureProperties($reflectionFunction);
        } else {
            $name = sprintf('<span class="__type-name">%s</span>', Str::escape($data::class));
            $properties = self::objectProperties($data);
        }

        $parts = [];

        foreach ($properties as [$property, $value]) {
            $parts[] = str_repeat(' ', $indent + self::INDENT_SPACES) . $property . ': ' . self::outputData($value, $indent + self::INDENT_SPACES);
        }

        return sprintf(
            '%s(<span class="__ref" id="__formwork-dump-ref-%d">#%2$d</span>) {%s%s}',
            $name,
            $id,
            $parts === [] ? "\n" : self::outputCollapsed($parts),
            str_repeat(' ', $indent),
        );
    }

    /**
     * Output the button to show and hide some lines, followed by the lines
     *
     * @param list<string> $lines
     */
    private static function outputCollapsed(array $lines): string
    {
        return sprintf("<span class=\"__formwork-dump-toggle\" onclick=\"__formwork_dump_toggle(this)\" data-target=\"__formwork-dump-id-%1\$d\">▼</span>\n<div class=\"__formwork-dump-collapsed\" id=\"__formwork-dump-id-%1\$d\">%2\$s</div>", ++self::$counter, implode("\n", $lines));
    }

    /**
     * Get the properties of an object, with their visibility
     *
     * @return iterable<array{string, mixed}>
     */
    private static function objectProperties(object $data): iterable
    {
        $privatePrefix = "\0" . $data::class . "\0";

        foreach ((array) $data as $property => $value) {
            [$visibility, $name] = match (true) {
                str_starts_with($property, "\0*\0")        => ['protected', substr($property, 3)],
                str_starts_with($property, $privatePrefix) => ['private', substr($property, strlen($privatePrefix))],
                default                                    => ['public', $property],
            };

            yield [sprintf('<span class="__visibility __visibility-%s" title="%s property">%1$s</span><span class="__type-property">%s</span>', $visibility, ucfirst($visibility), Str::escape($name)), $value];
        }
    }

    /**
     * Get the information about a closure which is available
     *
     * @return iterable<array{string, mixed}>
     */
    private static function closureProperties(ReflectionFunction $reflectionFunction): iterable
    {
        $properties = [
            'file'  => $reflectionFunction->getFileName(),
            'line'  => $reflectionFunction->getStartLine(),
            'scope' => $reflectionFunction->isStatic() ? null : $reflectionFunction->getClosureScopeClass()?->getName(),
            'class' => $reflectionFunction->isStatic() ? null : $reflectionFunction->getClosureCalledClass()?->getName(),
            'this'  => $reflectionFunction->getClosureThis(),
        ];

        foreach ($properties as $property => $value) {
            if ($value !== null && $value !== false) {
                yield ['<span class="__type-property">' . $property . '</span>', $value];
            }
        }
    }

    /**
     * Output the parameters and the return type of a closure
     */
    private static function outputClosureSignature(ReflectionFunction $reflectionFunction): string
    {
        $parameters = [];

        foreach ($reflectionFunction->getParameters() as $reflectionParameter) {
            $type = $reflectionParameter->getType();

            $parameters[] = ($type !== null ? self::outputType((string) $type) . ' ' : '')
                . ($reflectionParameter->isVariadic() ? '...' : '')
                . ($reflectionParameter->isPassedByReference() ? '&' : '')
                . '<span class="__type-property">$' . $reflectionParameter->getName() . '</span>';
        }

        $returnType = $reflectionFunction->getReturnType();

        return sprintf('<span class="__type-name">Closure</span>(%s)', implode(', ', $parameters))
            . ($returnType !== null ? ': ' . self::outputType((string) $returnType) : '');
    }

    /**
     * Output a type, distinguishing keywords from class names
     */
    private static function outputType(string $type): string
    {
        return (string) preg_replace_callback('/\??([^|&]+)/', static fn(array $matches): string => match ($matches[1]) {
            'bool', 'true', 'false', 'int', 'float', 'string', 'null', 'array', 'mixed', 'void', 'never', 'callable', 'iterable', 'resource' => sprintf('<span class="__type-keyword">%s</span>', $matches[0]),
            default                                                                                                                          => sprintf('<span class="__type-name">%s</span>', $matches[0]),
        }, $type);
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

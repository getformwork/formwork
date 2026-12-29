<?php

namespace Formwork\Languages;

use Formwork\Http\Request;
use Formwork\Services\Container;
use Formwork\Utils\Str;

/**
 * Creates the languages of the site from the configuration and the current request
 */
final readonly class LanguagesFactory
{
    public function __construct(
        private Container $container,
        private Request $request,
    ) {}

    /**
     * Create a new Languages instance
     *
     * @param array{available: list<string>, httpPreferred: bool, default?: string} $config
     */
    public function make(array $config): Languages
    {
        // Language codes are case insensitive and always written in lowercase in the names of the content files
        $available = array_map(strtolower(...), $config['available']);

        if (preg_match('~^/(' . implode('|', array_map(preg_quote(...), $available)) . ')(?:[/?]|$)~i', $this->request->uri(), $matches)) {
            $requested = $current = strtolower($matches[1]);
        }

        if ($config['httpPreferred']) {
            $languages = $this->request->languages();
            foreach (array_keys($languages) as $code) {
                // Try candidates: full code and base language
                // (e.g., "en-US" => ["en-us", "en"])
                $code = strtolower($code);
                foreach ([$code, Str::before($code, '-')] as $candidate) {
                    if (in_array($candidate, $available, true)) {
                        $preferred = $candidate;
                        break 2;
                    }
                }
            }
        }

        return $this->container->build(Languages::class, ['options' => [
            'available' => $available,
            'default'   => isset($config['default']) ? strtolower($config['default']) : $available[0] ?? null,
            'current'   => $current ?? null,
            'requested' => $requested ?? null,
            'preferred' => $preferred ?? null,
        ]]);
    }
}

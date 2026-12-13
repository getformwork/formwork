<?php

namespace Formwork\Panel;

use Closure;
use Formwork\Assets\Assets;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Session\MessageType;
use Formwork\Languages\LanguageCodes;
use Formwork\Panel\Actions\ActionCollection;
use Formwork\Panel\Events\PanelActionsLoadedEvent;
use Formwork\Panel\Events\PanelNavigationLoadedEvent;
use Formwork\Panel\Events\PanelSectionsLoadedEvent;
use Formwork\Panel\Modals\Modals;
use Formwork\Panel\Navigation\NavigationItemCollection;
use Formwork\Panel\Sections\SectionCollection;
use Formwork\Services\Container;
use Formwork\Translations\Translations;
use Formwork\Users\ColorScheme;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use UnexpectedValueException;

final class Panel
{
    private const string CSRF_TOKEN_NAME = 'panel';

    /**
     * Panel navigation items
     */
    private NavigationItemCollection $navigation;

    /**
     * Definitions of the groups of actions and sections, by config folder, file and group name
     *
     * @var array<string, array<string, array<string, array<string, array<string, mixed>>>>>
     */
    private array $groupsConfig = [];

    /**
     * Groups of actions already loaded, by group name
     *
     * @var array<string, ActionCollection>
     */
    private array $actions = [];

    /**
     * Groups of sections already loaded, by group name
     *
     * @var array<string, SectionCollection>
     */
    private array $sections = [];

    /**
     * Available panel translations
     *
     * @var array<string, string>
     */
    private array $availableTranslations;

    public function __construct(
        private readonly Container $container,
        private Config $config,
        private Request $request,
        private Users $users,
        private Modals $modals,
        private Translations $translations,
        private Assets $assets,
        private EventDispatcher $events,
    ) {}

    /**
     * Return whether a user is logged in
     */
    public function isLoggedIn(): bool
    {
        if (!$this->request->hasPreviousSession()) {
            return false;
        }
        return $this->users->loggedIn() !== null;
    }

    /**
     * Return currently logged in user
     *
     * @throws UserNotLoggedException If no user is logged in
     */
    public function user(): User
    {
        return $this->users->loggedIn()
            ?? throw new UserNotLoggedException('No user is logged in');
    }

    /**
     * Return the path to the panel
     */
    public function path(): string
    {
        return $this->config->getString('system.panel.path');
    }

    /**
     * Return a URI relative to the request root
     */
    public function uri(string $route = ''): string
    {
        return $this->panelUri() . ltrim($route, '/');
    }

    /**
     * Return panel root
     */
    public function panelRoot(): string
    {
        return Uri::normalize(Str::append($this->config->getString('system.panel.root'), '/'));
    }

    /**
     * Get the URI of the panel
     */
    public function panelUri(): string
    {
        return $this->request->root() . ltrim($this->panelRoot(), '/');
    }

    /**
     * Return the current route relative to the panel root
     *
     * @throws UnexpectedValueException If the request URI is outside the panel root
     */
    public function route(): string
    {
        $requestUri = Uri::normalize($this->request->uri());
        if (!str_starts_with($requestUri, $this->panelRoot())) {
            throw new UnexpectedValueException('The request URI is outside the panel root');
        }
        return '/' . Str::removeStart($requestUri, $this->panelRoot());
    }

    /**
     * Get the panel navigation
     *
     * The closures of the items, also those added by the listeners of `panelNavigationLoaded`, are called with the services.
     */
    public function navigation(): NavigationItemCollection
    {
        if (isset($this->navigation)) {
            return $this->navigation;
        }

        $translation = $this->translations->getCurrent();

        $navigation = NavigationItemCollection::fromArray(
            $this->container->call(require $this->config->getString('system.panel.config.navigation'), [
                'translation' => $translation,
            ])
        );

        $this->events->dispatch(new PanelNavigationLoadedEvent($navigation, $translation));

        return $this->navigation = $navigation->resolve(fn(Closure $closure) => $this->container->call($closure));
    }

    /**
     * Get the actions of a group, like `pages.editor.header`, that the user can see in the given context
     *
     * The groups are defined in the file of their section in the actions config folder, like `pages.php`.
     * The closures of the actions are called with the context variables, by name, and the services.
     *
     * @param array<string, mixed> $context
     *
     * @since 2.5.0
     */
    public function actions(string $group, array $context = []): ActionCollection
    {
        if (!isset($this->actions[$group])) {
            $translation = $this->translations->getCurrent();

            $this->actions[$group] = ActionCollection::fromArray($this->groupConfig('actions', $group));

            $this->events->dispatch(new PanelActionsLoadedEvent($group, $this->actions[$group], $translation));
        }

        $permissions = $this->user()->permissions();

        return $this->actions[$group]
            ->resolve(fn(Closure $closure) => $this->container->call($closure, $context))
            ->available(fn(string $permission) => $permissions->has($permission));
    }

    /**
     * Get the sections of a group, like `users.profile`, that the user can see in the given context
     *
     * The groups are defined in the file of their area in the sections config folder, like `users.php`.
     * The closures of the sections are called with the context variables, by name, and the services,
     * those giving the variables of their views only for the sections that are shown.
     *
     * @param array<string, mixed> $context
     *
     * @since 2.5.0
     */
    public function sections(string $group, array $context = []): SectionCollection
    {
        if (!isset($this->sections[$group])) {
            $translation = $this->translations->getCurrent();

            $this->sections[$group] = SectionCollection::fromArray($this->groupConfig('sections', $group));

            $this->events->dispatch(new PanelSectionsLoadedEvent($group, $this->sections[$group], $translation));
        }

        $permissions = $this->user()->permissions();
        $resolver = fn(Closure $closure) => $this->container->call($closure, $context);

        return $this->sections[$group]
            ->resolve($resolver, except: ['vars'])
            ->available(fn(string $permission) => $permissions->has($permission))
            ->resolve($resolver);
    }

    /**
     * Send a notification
     */
    public function notify(string $text, string|MessageType $type = MessageType::Info): void
    {
        $this->request->session()->messages()->add(is_string($type) ? MessageType::from($type) : $type, $text);
    }

    /**
     * Get notification from session data
     *
     * @return list<array{text: string, type: string, interval: int}>
     */
    public function notifications(): array
    {
        $messages = $this->request->session()->messages()->getAll() ?: null;

        if ($messages === null) {
            return [];
        }

        $interval = 5000;

        $notifications = [];

        foreach ($messages as $type => $message) {
            foreach ($message as $text) {
                $notifications[] = [
                    'text'     => $text,
                    'type'     => $type,
                    'interval' => $interval,
                ];
            }
        }

        return $notifications;
    }

    /**
     * Get Modals instance
     */
    public function modals(): Modals
    {
        return $this->modals;
    }

    /**
     * Get Assets instance
     *
     * @deprecated since 2.3.0 Use dependency injection to get the Assets service instead
     */
    public function assets(): Assets
    {
        trigger_error(sprintf('%s() is deprecated since Formwork 2.3.0. Use dependency injection to get the Assets service instead', __METHOD__), E_USER_DEPRECATED);
        return $this->assets;
    }

    /**
     * Get the actual panel color scheme
     *
     * If the user is logged in and has set a color scheme, it will be used.
     * Otherwise, the default color scheme from the configuration will be used.
     */
    public function colorScheme(): ColorScheme
    {
        $colorScheme = $this->colorSchemeOption();

        if ($colorScheme === ColorScheme::Auto) {
            // Get color scheme from cookie to avoid flash of incorrect color scheme
            return ColorScheme::tryFrom($this->request->cookies()->get('formwork_preferred_color_scheme', $colorScheme->value)) ?? $colorScheme;
        }

        return $colorScheme;
    }

    /**
     * Get compatible color schemes for the current color scheme option
     *
     * @return 'dark'|'light dark'|'light'
     */
    public function compatibleColorSchemes(): string
    {
        return $this->colorSchemeOption()->getCompatibleSchemes();
    }

    /**
     * Available translations helper
     *
     * @return array<string, string>
     */
    public function availableTranslations(): array
    {
        if (isset($this->availableTranslations)) {
            return $this->availableTranslations;
        }

        $translations = [];

        $path = $this->config->getString('system.translations.paths.panel');

        foreach (FileSystem::listFiles($path) as $file) {
            if (FileSystem::extension($file) === 'yaml') {
                $code = FileSystem::name($file);
                $translations[$code] = LanguageCodes::codeToNativeName($code) . " ({$code})";
            }
        }

        ksort($translations);

        return $this->availableTranslations = $translations;
    }

    /**
     * Get panel CSRF token name
     */
    public function getCsrfTokenName(): string
    {
        return self::CSRF_TOKEN_NAME;
    }

    /**
     * Get javascript app config
     *
     * @return array<string, mixed>
     */
    public function getAppConfig(): array
    {
        return $this->container->call(require $this->config->getString('system.panel.config.app'), [
            'translation' => $this->translations->getCurrent(),
        ]);
    }

    /**
     * Get the color scheme option (user's choice or default from config)
     */
    private function colorSchemeOption(): ColorScheme
    {
        return $this->isLoggedIn()
            ? $this->user()->colorScheme()
            : ColorScheme::from($this->config->getString('system.panel.colorScheme'));
    }

    /**
     * Get the definitions of a group, like `pages.editor.header`, from the file named after its first segment in the given config folder
     *
     * @return array<string, array<string, mixed>>
     */
    private function groupConfig(string $folder, string $group): array
    {
        $file = Str::before($group, '.');

        if (!isset($this->groupsConfig[$folder][$file])) {
            $path = FileSystem::joinPaths($this->config->getString("system.panel.config.{$folder}"), "{$file}.php");

            $this->groupsConfig[$folder][$file] = FileSystem::exists($path)
                ? $this->container->call(require $path, ['translation' => $this->translations->getCurrent()])
                : [];
        }

        return $this->groupsConfig[$folder][$file][$group] ?? [];
    }
}

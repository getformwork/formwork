<?php

namespace Formwork\Panel\Modals;

use Formwork\Config\Config;
use Formwork\Fields\FieldFactory;
use Formwork\Parsers\Yaml;
use Formwork\Plugins\Plugins;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use UnexpectedValueException;

final class ModalFactory
{
    public function __construct(
        private Config $config,
        private Translations $translations,
        private FieldFactory $fieldFactory,
        private ?Plugins $plugins = null,
    ) {}

    /**
     * Create a new Modal instance
     *
     * The modal is defined in a YAML file named after it in the modals folder of the panel, or, with a name like
     * `@plugin:{id}.{name}`, in the `modals` folder of the initialized plugin with that namespace. As for the views,
     * the dots in the name stand for subfolders.
     *
     * @throws UnexpectedValueException If no initialized plugin has the namespace of the modal
     */
    public function make(string $id): Modal
    {
        $file = $this->file($id);

        $data = FileSystem::exists($file) ? Yaml::parseFile($file) : [];

        return new Modal($id, $data, $this->translations->getCurrent(), $this->fieldFactory);
    }

    /**
     * Get the file defining a modal
     *
     * @throws UnexpectedValueException If no initialized plugin has the namespace of the modal
     */
    private function file(string $id): string
    {
        if (!str_starts_with($id, '@')) {
            return FileSystem::joinPaths($this->config->getString('system.panel.paths.modals'), str_replace('.', '/', $id) . '.yaml');
        }

        [$namespace, $name] = explode('.', substr($id, 1), 2) + [1 => ''];
        $name = str_replace('.', '/', $name);

        foreach ($this->plugins ?? [] as $plugin) {
            if ($plugin->isInitialized() && $plugin->namespace() === $namespace) {
                return FileSystem::joinPaths($plugin->path(), 'modals', "{$name}.yaml");
            }
        }

        throw new UnexpectedValueException(sprintf('Unknown namespace "%s" of the modal "%s"', $namespace, $id));
    }
}

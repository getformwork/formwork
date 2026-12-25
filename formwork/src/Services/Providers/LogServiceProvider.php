<?php

namespace Formwork\Services\Providers;

use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Log\Formatter\FormatterInterface;
use Formwork\Log\Formatter\JsonFormatter;
use Formwork\Log\Formatter\TextFormatter;
use Formwork\Log\Handler\FileHandler;
use Formwork\Log\Handler\HandlerInterface;
use Formwork\Log\Handler\StderrHandler;
use Formwork\Log\Logger;
use Formwork\Log\LoggerManager;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * @since 3.0.0
 */
final class LogServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(LoggerManager::class)
            ->onResolved($this->addHandlers(...));

        $container->define(Logger::class, static fn(LoggerManager $loggerManager) => $loggerManager->get(Logger::DEFAULT_CHANNEL))
            ->alias(LoggerInterface::class);

        $container->define('logger.deprecations', static fn(LoggerManager $loggerManager) => $loggerManager->get('deprecations'));
    }

    public function boot(App $app): void {}

    private function addHandlers(LoggerManager $loggerManager, Container $container, Config $config): void
    {
        foreach ($config->getArray('system.logs.handlers', []) as $handlerConfig) {
            $loggerManager->addHandler($this->buildHandler($container, $handlerConfig));
        }
    }

    /**
     * @param array{type?: string, path?: string, level?: string, formatter?: string, channels?: list<string>} $config
     */
    private function buildHandler(Container $container, array $config): HandlerInterface
    {
        $config['type'] ??= null;

        if (isset($config['formatter'])) {
            $config['formatter'] = $this->getFormatter($config['formatter']);
        }

        return match ($config['type']) {
            'file'   => $container->build(FileHandler::class, $config),
            'stderr' => $container->build(StderrHandler::class, $config),
            default  => throw new InvalidArgumentException(sprintf('Unknown log handler type: %s', $config['type'])),
        };
    }

    private function getFormatter(string $formatter): FormatterInterface
    {
        return match ($formatter) {
            'json'  => new JsonFormatter(),
            'text'  => new TextFormatter(),
            default => throw new InvalidArgumentException(sprintf('Unknown log formatter: %s', $formatter)),
        };
    }
}

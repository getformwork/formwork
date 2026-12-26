<?php

namespace Formwork\Statistics;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Http\Events\ResponseBeforeSendEvent;
use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Translations\Translations;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @since 3.0.0
 */
final class StatisticsServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(Statistics::class)
            ->parameter('options', static fn(Config $config) => $config->getArray('site.statistics'))
            ->parameter('translation', static fn(Translations $translations) => $translations->getCurrent());
    }

    public function boot(App $app): void
    {
        $app->events()->on('responseBeforeSend', function (ResponseBeforeSendEvent $responseBeforeSendEvent) use ($app): void {
            if ($this->isVisit($responseBeforeSendEvent->response(), $app)) {
                try {
                    $app->getService(Statistics::class)->trackVisit();
                } catch (Throwable $throwable) {
                    // The page must be displayed even if the visit cannot be saved
                    $app->getService(LoggerInterface::class)->error('Cannot track the visit: {message}', ['message' => $throwable->getMessage(), 'exception' => $throwable]);
                }
            }
        });
    }

    /**
     * Return whether a response displays a page of the site, also if the browser already has it
     */
    private function isVisit(Response $response, App $app): bool
    {
        $isPage = match ($response->status()) {
            ResponseStatus::OK          => str_starts_with((string) $response->headers()->get('Content-Type'), 'text/html'),
            ResponseStatus::NotModified => true,
            default                     => false,
        };

        return $isPage
            && !$response instanceof FileResponse
            && $app->config()->getBool('site.statistics.enabled')
            && (!$app->config()->getBool('system.panel.enabled') || !$app->router()->requestHasPrefix($app->config()->getString('system.panel.root')));
    }
}

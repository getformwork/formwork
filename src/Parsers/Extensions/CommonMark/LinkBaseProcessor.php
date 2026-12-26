<?php

namespace Formwork\Parsers\Extensions\CommonMark;

use Formwork\Site;
use Formwork\Utils\Uri;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\Config\ConfigurationInterface;

/**
 * Processor resolving the URIs of links and images from a base route
 */
class LinkBaseProcessor
{
    public function __construct(
        protected ConfigurationInterface $configuration,
    ) {}

    public function __invoke(DocumentParsedEvent $documentParsedEvent): void
    {
        /** @var ?Site $site */
        $site = $this->configuration->get('formwork/site');

        if ($site === null) {
            return;
        }

        /** @var string $baseRoute */
        $baseRoute = $this->configuration->get('formwork/baseRoute');

        foreach ($documentParsedEvent->getDocument()->iterator() as $node) {
            if (!$node instanceof Link && !$node instanceof Image) {
                continue;
            }

            // Skip images whose URL has already been resolved (e.g. by using cached images)
            if ($node->data->has('formwork/urlResolved')) {
                continue;
            }

            $uri = $node->getUrl();

            if ($uri === '') {
                continue;
            }

            // Process only if scheme is either null, 'http' or 'https'
            if (in_array(Uri::scheme($uri), [null, 'http', 'https'], true) && ((Uri::host($uri) === null || Uri::host($uri) === '') && $uri[0] !== '#')) {
                $relativeUri = Uri::resolveRelative($uri, $baseRoute);
                $uri = $site->uri($relativeUri, includeLanguage: false);
            }

            $node->setUrl($uri);
        }
    }
}

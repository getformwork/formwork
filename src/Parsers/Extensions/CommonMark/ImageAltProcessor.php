<?php

namespace Formwork\Parsers\Extensions\CommonMark;

use Formwork\Cms\Site;
use Formwork\Images\Image;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image as CommonMarkImage;
use League\Config\ConfigurationInterface;

class ImageAltProcessor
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

        /** @var bool $useCachedImages */
        $useCachedImages = $this->configuration->get('formwork/useCachedImages');

        /** @var string $altProperty */
        $altProperty = $this->configuration->get('formwork/imageAltProperty');

        $files = $site->findPage($baseRoute)?->files();

        if ($files === null) {
            return;
        }

        // URIs of the cached images, so that images used more than once are processed only the first time
        $resolved = [];

        foreach ($documentParsedEvent->getDocument()->iterator() as $node) {
            if (!$node instanceof CommonMarkImage) {
                continue;
            }

            $uri = $node->getUrl();

            if ($uri === '') {
                continue;
            }

            $file = $files->get($uri);

            if ($file === null) {
                continue;
            }

            if ($useCachedImages && $file instanceof Image) {
                $node->setUrl($resolved[$uri] ??= $file->process(forceCache: true, ignoreUnsupportedTransforms: true)->uri());
                $node->data->set('formwork/urlResolved', true);
            }

            if (($alt = $file->get($altProperty)) !== null) {
                $node->data->set('attributes/alt', $alt);
            }
        }
    }
}

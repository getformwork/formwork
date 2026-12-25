<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Languages\Languages;
use Formwork\Site;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Site::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class SiteTest extends TestCase
{
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->site(['title' => 'My site']);
    }

    public function testSiteIsStringifiedThroughItsTitle(): void
    {
        $this->assertSame('My site', (string) $this->site);
        $this->assertSame('site', $this->site->getModelIdentifier());
    }

    public function testUrisIncludeTheLanguageOnlyWhenNeeded(): void
    {
        $root = rtrim(App::instance()->request()->root(), '/');
        TestApplication::replaceService(Languages::class, new Languages(['available' => ['en', 'it'], 'default' => 'en', 'current' => 'it']));

        $this->assertSame("{$root}/it/", $this->site->uri());
        $this->assertSame("{$root}/it/about/", $this->site->uri('/about/'));
        $this->assertSame("{$root}/en/about/", $this->site->uri('/about/', 'en'));
        $this->assertSame("{$root}/about/", $this->site->uri('/about/', includeLanguage: false));
    }

    // Route aliases

    public function testRouteAliasesAreNormalized(): void
    {
        $site = $this->site();
        $site->set('routeAliases', ['/old-url/' => 'new-url', 'plain' => '/target/']);

        $this->assertSame(['old-url' => '/new-url/', 'plain' => '/target/'], $site->routeAliases());
        $this->assertSame('/new-url/', $site->resolveRouteAlias('old-url'));
        $this->assertNull($site->resolveRouteAlias('unknown'));
    }

    // Metadata

    public function testMetadataIncludesTheDefaultsAndTheConfiguredValues(): void
    {
        $site = $this->site();
        $site->set('metadata', ['description' => 'A site', 'robots' => 'noindex']);

        $metadata = $site->metadata();

        $this->assertSame('A site', $metadata->get('description')?->content());
        $this->assertSame('noindex', $metadata->get('robots')?->content());
        $this->assertSame('utf-8', $metadata->get('charset')?->content());
    }

    public function testMetadataIsBuiltOnce(): void
    {
        $this->assertSame($this->site->metadata(), $this->site->metadata());
    }

    // Misc

    public function testSchemeIsTheOneOfTheSiteOptions(): void
    {
        $this->assertSame('config.site', $this->site->scheme()->id());
    }

    public function testFilesOfTheSiteHaveAnAllowedExtension(): void
    {
        $config = App::instance()->config();
        $filesPath = $config->getString('system.files.paths.site');
        $path = TESTS_TMP_PATH . '/site-files';
        FileSystem::createDirectory($path);
        FileSystem::write($path . '/image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        FileSystem::write($path . '/image.svg.meta.yaml', "alt: Image\n");
        FileSystem::write($path . '/script.php', '<?php');
        $config->set('system.files.paths.site', $path);

        try {
            $files = $this->site->files();

            $this->assertSame(['image.svg'], $files->keys());
            $this->assertSame('Image', $files->get('image.svg')?->get('alt'));
            $this->assertSame($files, $this->site->files());
        } finally {
            $config->set('system.files.paths.site', $filesPath);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function site(array $data = []): Site
    {
        return new Site(['metadata' => [], ...$data], App::instance()->config());
    }
}

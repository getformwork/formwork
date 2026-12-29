<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Http\Request;
use Formwork\Languages\Languages;
use Formwork\Pages\PageCollection;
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

    public function testAbsoluteUrisIncludeTheHostOfTheRequest(): void
    {
        TestApplication::replaceRequest(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'example.test', 'SERVER_PORT' => '443', 'HTTPS' => 'on']));

        $this->assertSame('https://example.test/about/', $this->site->absoluteUri('/about/'));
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

        $site->set('metadata', ['description' => 'Another one']);

        $this->assertSame('Another one', $site->metadata()->get('description')?->content());
        $this->assertFalse($site->metadata()->has('robots'));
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

    public function testValuesAreStoredAsTheyAreEvenIfTheirKeysAreReserved(): void
    {
        $site = $this->site(['title' => '  padded  ', 'extra.nested' => 'deep', 'pages' => 'ignored']);

        $this->assertSame('  padded  ', $site->data()['title']);
        $this->assertSame('deep', $site->get('extra.nested'));
        $this->assertInstanceOf(PageCollection::class, $site->pages());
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

<?php

use Formwork\Fields\Field;
use Formwork\Http\Files\UploadedFile;
use Formwork\Pages\Page;
use Formwork\Rector\Rules\PageMethodCallRector;
use Formwork\Rector\Rules\SiteMethodCallRector;
use Formwork\Router\Router;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Users;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\MethodCallRename;

// The rules are not part of the autoloaded classes
require_once __DIR__ . '/Rules/PageMethodCallRector.php';
require_once __DIR__ . '/Rules/SiteMethodCallRector.php';

$renamedClasses = [
    'Formwork\Assets\Exceptions\AssetNotFoundException'              => 'Formwork\Utils\Exceptions\FileNotFoundException',
    'Formwork\Backup\Utils\ZipErrors'                                => 'Formwork\Backup\ZipErrors',
    'Formwork\Commands\BackupCommand'                                => 'Formwork\Backup\Commands\BackupCommand',
    'Formwork\Cms\App'                                               => 'Formwork\App',
    'Formwork\Cms\Events\ExceptionThrownEvent'                       => 'Formwork\Events\ExceptionThrownEvent',
    'Formwork\Cms\Events\ResponseBeforeSendEvent'                    => 'Formwork\Http\Events\ResponseBeforeSendEvent',
    'Formwork\Cms\Events\RoutesAfterLoadEvent'                       => 'Formwork\Router\Events\RoutesAfterLoadEvent',
    'Formwork\Cms\Events\RoutesBeforeLoadEvent'                      => 'Formwork\Router\Events\RoutesBeforeLoadEvent',
    'Formwork\Cms\Site'                                              => 'Formwork\Site',
    'Formwork\Cms\UriGenerator'                                      => 'Formwork\Router\UriGenerator',
    'Formwork\Data\AbstractCollection'                               => 'Formwork\Collections\AbstractCollection',
    'Formwork\Data\Collection'                                       => 'Formwork\Collections\Collection',
    'Formwork\Data\CollectionDataProxy'                              => 'Formwork\Collections\CollectionDataProxy',
    'Formwork\Data\Contracts\Paginable'                              => 'Formwork\Collections\Paginable',
    'Formwork\Data\Pagination'                                       => 'Formwork\Collections\Pagination',
    'Formwork\Exceptions\RecursionException'                         => 'Formwork\Fields\Exceptions\RecursionException',
    'Formwork\Exceptions\TranslatedException'                        => 'Formwork\Translations\Exceptions\TranslatedException',
    'Formwork\Fields\Layout\Section'                                 => 'Formwork\Fields\Layout\LayoutItem',
    'Formwork\Fields\Layout\SectionCollection'                       => 'Formwork\Fields\Layout\LayoutItemCollection',
    'Formwork\Fields\Layout\Tab'                                     => 'Formwork\Fields\Layout\LayoutItem',
    'Formwork\Fields\Layout\TabCollection'                           => 'Formwork\Fields\Layout\LayoutItemCollection',
    'Formwork\Files\Services\FileUploader'                           => 'Formwork\Files\FileUploader',
    'Formwork\Http\Utils\DeviceType'                                 => 'Formwork\Statistics\DeviceType',
    'Formwork\Http\Utils\IpAnonymizer'                               => 'Formwork\Statistics\IpAnonymizer',
    'Formwork\Http\Utils\Visitor'                                    => 'Formwork\Statistics\Visitor',
    'Formwork\Images\Exception\ImageException'                       => 'Formwork\Images\Exceptions\ImageException',
    'Formwork\Images\Exception\UnsupportedConversionException'       => 'Formwork\Images\Exceptions\UnsupportedFeatureException',
    'Formwork\Images\Exception\UnsupportedTransformsException'       => 'Formwork\Images\Exceptions\UnsupportedFeatureException',
    'Formwork\Images\Exception\UnsupportedTypeException'             => 'Formwork\Images\Exceptions\UnsupportedTypeException',
    'Formwork\Images\Handler\Exceptions\UnsupportedFeatureException' => 'Formwork\Images\Exceptions\UnsupportedFeatureException',
    'Formwork\Log\Registry'                                          => 'Formwork\Data\Registry',
    'Formwork\Model\Model'                                           => 'Formwork\Content\Model',
    'Formwork\Pages\ContentFile'                                     => 'Formwork\Pages\Store\ContentFile',
    'Formwork\Panel\Controllers\OptionsController'                   => 'Formwork\Panel\Controllers\ConfigController',
    'Formwork\Panel\Events\PanelOptionsSavedEvent'                   => 'Formwork\Panel\Events\PanelConfigSavedEvent',
    'Formwork\Panel\Utils\DateFormats'                               => 'Formwork\Panel\DateFormats',
    'Formwork\Plugins\Events\PluginOptionsSavedEvent'                => 'Formwork\Plugins\Events\PluginConfigSavedEvent',
    'Formwork\Sanitizer\Parser\Html5Parser'                          => 'Formwork\Sanitizer\Parser\HtmlParser',
    'Formwork\Sanitizer\Parser\PhpDomParser'                         => 'Formwork\Sanitizer\Parser\XmlParser',
    'Formwork\Security\CsrfToken'                                    => 'Formwork\Http\Session\CsrfToken',
    'Formwork\Traits\Methods'                                        => 'Formwork\Data\Traits\Methods',
    'Formwork\Traits\StaticClass'                                    => 'Formwork\Utils\StaticClass',
    'Formwork\Users\Exceptions\UserImageNotFoundException'           => 'UnexpectedValueException',
    'Formwork\Users\Utils\Password'                                  => 'Formwork\Users\Password',
    'Formwork\View\Exceptions\ViewResolutionException'               => 'Formwork\Utils\Exceptions\FileNotFoundException',
];

// Without the previous names Rector would not know the type of the objects, and so which of their methods to rename
foreach ($renamedClasses as $previousName => $name) {
    // The classes of the plugins are missing if these are not installed
    if (class_exists($name) || interface_exists($name) || trait_exists($name)) {
        class_alias($name, $previousName);
    }
}

/**
 * Update templates and plugins written for Formwork 2.x to the names of classes and methods of Formwork 3.0
 *
 * Usage: `vendor/bin/rector process site --config <path of this file>`
 */
return RectorConfig::configure()
    // Removing unused imports breaks the templates mixing PHP and HTML
    ->withImportNames(importShortClasses: false, removeUnusedImports: false)
    ->withRules([PageMethodCallRector::class, SiteMethodCallRector::class])
    ->withConfiguredRule(RenameMethodRector::class, [
        new MethodCallRename(Field::class, 'parent', 'parentCollection'),
        new MethodCallRename(Page::class, 'isPublished', 'published'),
        new MethodCallRename(Router::class, 'request', 'requestPath'),
        new MethodCallRename(Router::class, 'setRequest', 'setRequestPath'),
        new MethodCallRename(TranslatedException::class, 'getLanguageString', 'getTranslationKey'),
        new MethodCallRename(UploadedFile::class, 'getErrorTranslationString', 'getErrorTranslationKey'),
        new MethodCallRename(Users::class, 'loggedIn', 'current'),
    ])
    ->withConfiguredRule(RenameClassRector::class, $renamedClasses);

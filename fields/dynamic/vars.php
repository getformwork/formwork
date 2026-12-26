<?php

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Languages\LanguageCodes;
use Formwork\Site;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\Utils\MimeType;

return function (App $app, Config $config, Site $site, Users $users) {
    return [
        'site' => $site,

        // Get a type of content by name, e.g. `content('pages').where('isPublished', true).get`
        'content' => $app->content(...),

        'users' => $users,

        // The logged in user, if any. In the schemes of the users it's replaced by the user to which the fields belong
        'user' => $users->loggedIn(),

        'languages' => [
            'names' => LanguageCodes::names(),
        ],

        'mimeTypes' => [
            'getExtensionTypes' => MimeType::extensionTypes(...),
        ],

        'translations' => [
            // Languages in which Formwork is translated, that users can choose
            'available' => function () use ($config): array {
                $translations = [];

                foreach (FileSystem::listFiles($config->getString('system.translations.paths.system')) as $file) {
                    $code = FileSystem::name($file);
                    $translations[$code] = LanguageCodes::codeToNativeName($code) . " ({$code})";
                }

                ksort($translations);

                return $translations;
            },
        ],
    ];
};

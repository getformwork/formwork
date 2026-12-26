<?php

use Formwork\App;
use Formwork\Languages\LanguageCodes;
use Formwork\Panel\DateFormats;
use Formwork\Site;
use Formwork\Users\Users;
use Formwork\Utils\MimeType;

return function (App $app, Site $site, Users $users) {
    return [
        'site' => $site,

        // Get a type of content by name, e.g. `content('pages').where('isPublished', true).get`
        'content' => $app->content(...),

        'users' => $users,

        // The logged in user, if any. In the schemes of the users it's replaced by the user to which the fields belong
        'user' => $users->loggedIn(),

        'dateFormats' => [
            'date'      => DateFormats::date(),
            'hour'      => DateFormats::hour(),
            'timezones' => DateFormats::timezones(),
        ],

        'languages' => [
            'names' => LanguageCodes::names(),
        ],

        'mimeTypes' => [
            'getExtensionTypes' => MimeType::extensionTypes(...),
        ],

        'panel' => [
            // Resolving the panel changes the current translation, so do it only if needed
            'availableTranslations' => fn() => $app->panel()->availableTranslations(),
        ],
    ];
};

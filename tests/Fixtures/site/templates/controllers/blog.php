<?php

use Formwork\Http\RedirectResponse;
use Formwork\Pages\Exceptions\PageNotFoundException;

$posts = $page->children()->published();

if ($router->params()->has('taxonomy')) {
    $posts = $posts->havingTaxonomy([$router->params()->get('taxonomy') => [$router->params()->get('taxonomyTerm')]], slug: true);
}

$posts = $posts->paginate($page->postsPerPage(), (int) $router->params()->get('paginationPage', 1));

if ($posts->isEmpty() || !$posts->pagination()->has((int) $router->params()->get('paginationPage', 1))) {
    throw new PageNotFoundException();
}

if (($uri = $page->get('redirectTo')) !== null) {
    return new RedirectResponse($uri);
}

return ['posts' => $posts];

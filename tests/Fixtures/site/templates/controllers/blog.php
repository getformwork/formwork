<?php

$posts = $page->children()->published();

if ($router->params()->has('taxonomy')) {
    $posts = $posts->havingTaxonomy([$router->params()->get('taxonomy') => [$router->params()->get('taxonomyTerm')]], slug: true);
}

$posts = $posts->paginate($page->postsPerPage(), (int) $router->params()->get('paginationPage', 1));

if ($posts->isEmpty() || !$posts->pagination()->has((int) $router->params()->get('paginationPage', 1))) {
    $app->setCurrent($app->content('pages')->error());
}

return ['posts' => $posts];

<?php

use Formwork\Http\Utils\Header;
use Formwork\Http\ResponseStatus;
use Formwork\Utils\Str;

// Posts are the published children of the blog page, from the most recent as defined in the scheme
$posts = $page->children()->published();

// The taxonomy term the posts are filtered by, if any
$taxonomyTerm = null;

// If the route has the param `{taxonomy}`
if ($router->params()->has('taxonomy')) {
    $taxonomy = $router->params()->get('taxonomy');
    $taxonomyTermSlug = $router->params()->get('taxonomyTerm');

    // Filter posts by the taxonomy term provided in the `{taxonomyTerm}` param
    $posts = $posts->havingTaxonomy(
        [$taxonomy => [$taxonomyTermSlug]],
        slug: true // Use slugs for matching terms
    );

    // Get the term as written in the posts, to display it instead of its slug
    foreach ($posts->first()?->taxonomy()[$taxonomy] ?? [] as $term) {
        if (Str::slug($term) === $taxonomyTermSlug) {
            $taxonomyTerm = $term;
            break;
        }
    }
}

// Get the param `{paginationPage}` from the route and cast its value to integer
$paginationPage = (int) $router->params()->get('paginationPage', 1);

// Paginate the posts
$posts = $posts->paginate($page->postsPerPage(), $paginationPage);

// Permanently redirect to the URI of the first page (without the `/page/{paginationPage}/`)
// if the `paginationPage` param is given and equals `1`
if ($router->params()->has('paginationPage') && $paginationPage === 1) {
    Header::redirect($posts->pagination()->firstPageUri(), ResponseStatus::MovedPermanently);
}

// If we have no posts or the `paginationPage` params refer to an nonexistent page
// go to the error page
if ($posts->isEmpty() || !$posts->pagination()->has($paginationPage)) {
    $site->setCurrentPage($site->errorPage());
}

return [
    'posts'        => $posts,
    'pagination'   => $posts->pagination(),
    'taxonomyTerm' => $taxonomyTerm,
];

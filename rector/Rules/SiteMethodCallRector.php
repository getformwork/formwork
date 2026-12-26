<?php

namespace Formwork\Rector\Rules;

use Formwork\App;
use Formwork\Pages\PageCollection;
use Formwork\Pages\Pages;
use Formwork\Site;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;

/**
 * Replace the methods of the site which gave access to single pages, languages, templates and schemes
 */
final class SiteMethodCallRector extends AbstractRector
{
    /**
     * Methods of the site and the ones replacing them, called on its pages
     */
    public const array PAGES_METHODS = [
        'children'         => 'children',
        'contentPath'      => 'path',
        'descendants'      => 'all',
        'errorPage'        => 'error',
        'findPage'         => 'find',
        'indexPage'        => 'index',
        'lastModifiedTime' => 'lastModifiedTime',
        'modifiedSince'    => 'modifiedSince',
        'pages'            => 'children',
    ];

    /**
     * Methods of the site and the ones replacing them, called on the app
     */
    public const array APP_METHODS = [
        'currentPage'    => 'currentPage',
        'languages'      => 'languages',
        'schemes'        => 'schemes',
        'setCurrentPage' => 'setCurrentPage',
        'templates'      => 'templates',
    ];

    /**
     * Attribute of the calls to `pages()` which are already updated, as in the site there is a method with the same name
     */
    private const string UPDATED = 'formwork_updated';

    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class];
    }

    /**
     * @param MethodCall|NullsafeMethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        $method = $this->getName($node->name);

        // The outer calls are visited first
        if ($method !== null && $this->isPagesCall($node->var) && $this->isMethodOfPages($method, $node)) {
            $node->var->setAttribute(self::UPDATED, true);
            return null;
        }

        if ($method === null || $node->getAttribute(self::UPDATED) === true || !$this->isSite($node->var)) {
            return null;
        }

        if (isset(self::PAGES_METHODS[$method])) {
            $pages = new MethodCall($node->var, 'pages');
            $pages->setAttribute(self::UPDATED, true);
            return new MethodCall($pages, self::PAGES_METHODS[$method], $node->args);
        }

        if (isset(self::APP_METHODS[$method])) {
            return new MethodCall($this->app($node), self::APP_METHODS[$method], $node->args);
        }

        return null;
    }

    /**
     * Return whether an expression is the site. The variables of templates have no type, so their name is used
     */
    private function isSite(Expr $expr): bool
    {
        return $this->isName($expr, 'site') && $expr instanceof Variable
            || $this->isSiteGetter($expr)
            || $this->isObjectType($expr, new ObjectType(Site::class));
    }

    /**
     * Return whether an expression is a call to the method `site()` of any object, e.g. `$page->site()`
     *
     * @phpstan-assert-if-true MethodCall|NullsafeMethodCall $expr
     */
    private function isSiteGetter(Expr $expr): bool
    {
        return ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $this->isName($expr->name, 'site');
    }

    /**
     * Return whether an expression is a call to the method `pages()` of the site
     *
     * @phpstan-assert-if-true MethodCall|NullsafeMethodCall $expr
     */
    private function isPagesCall(Expr $expr): bool
    {
        return ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $this->isName($expr->name, 'pages') && $this->isSite($expr->var);
    }

    /**
     * Return whether a method called on the pages of the site is one of Formwork 3.0, and not of the collection returned before
     */
    private function isMethodOfPages(string $method, MethodCall|NullsafeMethodCall $node): bool
    {
        // It accepted only functions
        if ($method === 'find') {
            $argument = $node->args[0] ?? null;
            return !$argument instanceof Arg || !$argument->value instanceof Closure && !$argument->value instanceof ArrowFunction;
        }

        return method_exists(Pages::class, $method) && !method_exists(PageCollection::class, $method);
    }

    /**
     * Return the expression to get the app where the given call is made
     */
    private function app(MethodCall|NullsafeMethodCall $node): Expr
    {
        if ($this->isSiteGetter($node->var) && $this->isApp($node->var->var)) {
            return $node->var->var;
        }

        $scope = $node->getAttribute(AttributeKey::SCOPE);

        if (!$scope instanceof Scope || $this->hasAppVariable($scope)) {
            return new Variable('app');
        }

        return new StaticCall(new FullyQualified(App::class), 'instance');
    }

    private function isApp(Expr $expr): bool
    {
        return $expr instanceof Variable && $this->isName($expr, 'app')
            || $this->isObjectType($expr, new ObjectType(App::class));
    }

    /**
     * Return whether `$app` can be used, which is always available in templates but not in functions and classes
     */
    private function hasAppVariable(Scope $scope): bool
    {
        return $scope->hasVariableType('app')->yes()
            || !$scope->isInClass() && $scope->getFunction() === null && !$scope->isInAnonymousFunction();
    }
}

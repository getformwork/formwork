<?php

namespace Formwork\Rector\Rules;

use Formwork\App;
use Formwork\Site;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;

/**
 * Replace the methods of the site which gave access to pages, languages, templates, users and schemes
 */
final class SiteMethodCallRector extends AbstractRector
{
    /**
     * Methods of the site and the ones replacing them, called on the `pages` content type
     */
    public const array PAGES_METHODS = [
        'children'         => 'topLevel',
        'contentPath'      => 'path',
        'descendants'      => 'all',
        'errorPage'        => 'error',
        'findPage'         => 'find',
        'indexPage'        => 'index',
        'lastModifiedTime' => 'lastModifiedTime',
        'modifiedSince'    => 'modifiedSince',
        'pages'            => 'topLevel',
    ];

    /**
     * Methods of the site and the ones replacing them, called on the app
     */
    public const array APP_METHODS = [
        'currentPage'    => 'current',
        'languages'      => 'languages',
        'schemes'        => 'schemes',
        'setCurrentPage' => 'setCurrent',
        'templates'      => 'templates',
        'users'          => 'users',
    ];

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

        if ($method === null || !$this->isSite($node->var)) {
            return null;
        }

        if (isset(self::PAGES_METHODS[$method])) {
            $pages = new MethodCall($this->app($node), 'content', [new Arg(new String_('pages'))]);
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

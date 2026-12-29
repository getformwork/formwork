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
 * Replace the methods of the site which gave access to single pages, the logged in user, languages, templates and schemes
 */
final class SiteMethodCallRector extends AbstractRector
{
    /**
     * Methods of the site and the ones replacing them, called on the content type of the pages
     */
    public const array PAGES_METHODS = [
        'contentPath'      => 'path',
        'descendants'      => 'all',
        'errorPage'        => 'error',
        'findPage'         => 'find',
        'indexPage'        => 'index',
        'lastModifiedTime' => 'lastModifiedTime',
        'modifiedSince'    => 'modifiedSince',
    ];

    /**
     * Methods of the users of the site and the ones replacing them, called on the content type of the users
     */
    public const array USERS_METHODS = [
        'availableRoles' => 'availableRoles',
        'loggedIn'       => 'current',
        'roles'          => 'roles',
    ];

    /**
     * Methods of the site and the ones replacing them, called on the app
     */
    public const array APP_METHODS = [
        'languages' => 'languages',
        'schemes'   => 'schemes',
        'templates' => 'templates',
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

        if ($method === null) {
            return null;
        }

        if (isset(self::USERS_METHODS[$method]) && $this->isUsersCall($node->var)) {
            return new MethodCall($this->content($node->var->var, 'users'), self::USERS_METHODS[$method], $node->args);
        }

        if (!$this->isSite($node->var)) {
            return null;
        }

        // The children of the site were the same as its pages
        if ($method === 'children') {
            return new MethodCall($node->var, 'pages');
        }

        if (isset(self::PAGES_METHODS[$method])) {
            return new MethodCall($this->content($node->var, 'pages'), self::PAGES_METHODS[$method], $node->args);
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
     * Return whether an expression is a call to the method `users()` of the site
     *
     * @phpstan-assert-if-true MethodCall|NullsafeMethodCall $expr
     */
    private function isUsersCall(Expr $expr): bool
    {
        return ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $this->isName($expr->name, 'users') && $this->isSite($expr->var);
    }

    /**
     * Return the expression to get a content type of the site
     */
    private function content(Expr $site, string $name): MethodCall
    {
        return new MethodCall($site, 'content', [new Arg(new String_($name))]);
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

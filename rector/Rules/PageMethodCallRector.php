<?php

namespace Formwork\Rector\Rules;

use Formwork\Pages\Page;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;

/**
 * Replace the methods of the pages which were the same as other ones
 */
final class PageMethodCallRector extends AbstractRector
{
    /**
     * Methods of the pages and the ones replacing them
     */
    public const array RENAMED_METHODS = [
        'contentPath'         => 'path',
        'contentRelativePath' => 'relativePath',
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

        if (!isset(self::RENAMED_METHODS[$method ?? '']) || !$this->isPage($node->var)) {
            return null;
        }

        $node->name = new Identifier(self::RENAMED_METHODS[$method]);

        return $node;
    }

    /**
     * Return whether an expression is a page. The variables of templates have no type, so their name is used
     */
    private function isPage(Expr $expr): bool
    {
        return $expr instanceof Variable && $this->isName($expr, 'page')
            || $this->isObjectType($expr, new ObjectType(Page::class));
    }
}

<?php

namespace Formwork\Rector\Rules;

use Formwork\Pages\Page;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;

/**
 * Replace the methods of the pages which were the same as other ones or as a comparison with their result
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

    /**
     * Methods which returned whether a page has any of the pages given by the ones replacing them
     */
    public const array EXISTENCE_METHODS = [
        'hasAncestors'   => 'ancestors',
        'hasDescendants' => 'descendants',
        'hasSiblings'    => 'siblings',
    ];

    /**
     * Methods which compared a page with another one
     */
    public const array COMPARISON_METHODS = ['isAncestorOf', 'isChildOf', 'isParentOf', 'isSiblingOf'];

    public function getNodeTypes(): array
    {
        return [BooleanNot::class, MethodCall::class, NullsafeMethodCall::class];
    }

    /**
     * @param BooleanNot|MethodCall|NullsafeMethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        // Negations are visited before their content, so that they are not repeated
        if ($node instanceof BooleanNot) {
            return $node->expr instanceof MethodCall && $this->isPage($node->expr->var)
                ? $this->absence($node->expr->var, (string) $this->getName($node->expr->name))
                : null;
        }

        $method = $this->getName($node->name);

        if ($method === null || !$this->isPage($node->var)) {
            return null;
        }

        if (isset(self::RENAMED_METHODS[$method])) {
            $node->name = new Identifier(self::RENAMED_METHODS[$method]);
            return $node;
        }

        // Without a page these methods were not called, while the comparisons would be made with `null`
        if ($node instanceof NullsafeMethodCall) {
            return null;
        }

        if ($method === 'hasParent') {
            return new NotIdentical(new MethodCall($node->var, 'parent'), $this->nodeFactory->createNull());
        }

        if (($absence = $this->absence($node->var, $method)) !== null) {
            return new BooleanNot($absence);
        }

        $page = $node->getArgs()[0]->value ?? null;

        if ($page === null || !in_array($method, self::COMPARISON_METHODS, true)) {
            return null;
        }

        return match ($method) {
            'isAncestorOf' => new MethodCall($page, 'isDescendantOf', $this->nodeFactory->createArgs([$node->var])),
            'isChildOf'    => new Identical(new MethodCall($node->var, 'parent'), $page),
            'isParentOf'   => new Identical(new MethodCall($page, 'parent'), $node->var),
            'isSiblingOf'  => new MethodCall(new MethodCall($page, 'siblings'), 'contains', $this->nodeFactory->createArgs([$node->var])),
        };
    }

    /**
     * Get the expression which is true when a page has none of the pages a method was about
     */
    private function absence(Expr $page, string $method): Identical|MethodCall|null
    {
        return match (true) {
            $method === 'hasParent'                 => new Identical(new MethodCall($page, 'parent'), $this->nodeFactory->createNull()),
            isset(self::EXISTENCE_METHODS[$method]) => new MethodCall(new MethodCall($page, self::EXISTENCE_METHODS[$method]), 'isEmpty'),
            default                                 => null,
        };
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

<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodingStyle\Rector\FuncCall\StrictArraySearchRector;
use Rector\CodingStyle\Rector\FuncCall\StrictInArrayRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\RemoveAlwaysTrueIfConditionRector;
use Rector\DeadCode\Rector\Property\RemoveDefaultValueFromAssignedPropertyRector;
use Rector\Php80\Rector\Switch_\ChangeSwitchToMatchRector;
use Rector\PHPUnit\CodeQuality\Rector\StmtsAwareInterface\DeclareStrictTypesTestsRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureNeverReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

return RectorConfig::configure()
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        phpunitCodeQuality: true,
        phpunitMockToStub: true,
        phpunitNarrowAsserts: true,
    )
    ->withComposerBased()
    ->withImportNames(
        importShortClasses: false,
    )
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/server.php',
    ])
    ->withRules([
        StrictInArrayRector::class,
        StrictArraySearchRector::class,
    ])
    ->reportUnusedSkips()
    ->withSkip([
        __DIR__ . '/tests/Fixtures',
        __DIR__ . '/tests/Unit/*/Fixtures/*',
        AddArrowFunctionReturnTypeRector::class,
        AddClosureNeverReturnTypeRector::class,
        ChangeSwitchToMatchRector::class,
        ClosureReturnTypeRector::class,
        DeclareStrictTypesTestsRector::class,
        DirnameDirConcatStringToDirectStringPathRector::class,
        ExplicitNullableObjectInstanceRector::class,
        RemoveAlwaysTrueIfConditionRector::class => [
            __DIR__ . '/src/Users/Password.php',
        ],
        RemoveDefaultValueFromAssignedPropertyRector::class,
        SafeDeclareStrictTypesRector::class,
    ]);

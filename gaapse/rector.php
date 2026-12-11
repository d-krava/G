<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Pest\Rector\Set\PestSetList;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Property\RemoveUnusedPrivatePropertyRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/public',
        __DIR__ . '/bin',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    // uncomment to reach your current PHP version
    ->withPhpSets()
    ->withComposerBased(
        twig: true,
        doctrine: false,
    )
    ->withImportNames(removeUnusedImports: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        instanceOf: true,
        earlyReturn: true,
        rectorPreset: true,
    )
    ->withSets([
        PestSetList::CODING_STYLE,
    ])
    ->withSkip([
        RemoveUnusedPrivatePropertyRector::class => [
            __DIR__ . '/src/Console/SynchronizePastellAccountWithGaapse.php',
        ],
    ])
    // ->withCodeQualityLevel(98)
    // ->withCodingStyleLevel(39)
    // ->withDeadCodeLevel(70)
    // ->withTypeCoverageLevel(74)
;
/*
->withPreparedSets(
    deadCode: true,
    codeQuality: true,
    codingStyle: true,
    typeDeclarations: true,
    privatization: true,
    naming: false, // we don't want the method param name to match the type name
    instanceOf: true,
    earlyReturn: true,
    strictBooleans: true,
    carbon: false,
    rectorPreset: true,
    phpunitCodeQuality: false,
    doctrineCodeQuality: true,
    symfonyCodeQuality: false,
    symfonyConfigs: false,
)

;
*/

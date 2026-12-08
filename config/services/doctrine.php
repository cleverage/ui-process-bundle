<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/UiProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Public: registered when the bundle boots (see CleverAgeUiProcessBundle::boot())
    $services->set('cleverage_ui_process.entity_classes', EntityClasses::class)
        ->public()
        ->args([
            [], // The configured classes: set by the extension (entities)
        ]);
};

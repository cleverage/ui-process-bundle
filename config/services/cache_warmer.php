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

use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.cache_warmer.launch_forms', LaunchFormsCacheWarmer::class)
        ->private()
        ->args([
            service('cleverage_ui_process.manager.process_configuration'),
        ])
        ->tag('kernel.cache_warmer');

    $services->alias(LaunchFormsCacheWarmer::class, 'cleverage_ui_process.cache_warmer.launch_forms');

    $services->set('cleverage_ui_process.cache_warmer.entities', EntitiesCacheWarmer::class)
        ->private()
        ->args([
            service('doctrine'),
            [], // The configured classes: set by the extension (entities)
        ])
        ->tag('kernel.cache_warmer');
};

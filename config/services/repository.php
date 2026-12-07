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

use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.repository.process_execution', ProcessExecutionRepository::class)
        // Lazy: the Monolog handlers of the bundle depend on it, and its constructor loads the metadata of the entity,
        // which must not happen when the kernel boots (DoctrineMetadataCacheWarmer fails on cache:clear in prod)
        ->lazy(true)
        ->private()
        ->args([
            service('doctrine.orm.entity_manager'),
            service('doctrine'),
        ]);

    $services->alias(ProcessExecutionRepository::class, 'cleverage_ui_process.repository.process_execution');

    $services->set('cleverage_ui_process.repository.process_schedule', ProcessScheduleRepository::class)
        ->private()
        ->args([
            service('doctrine.orm.entity_manager'),
        ]);

    $services->alias(ProcessScheduleRepository::class, 'cleverage_ui_process.repository.process_schedule');
};

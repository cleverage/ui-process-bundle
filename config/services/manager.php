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

use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Manager\UploadedFileManager;
use CleverAge\UiProcessBundle\StopChecker\ProcessExecutionStopChecker;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.manager.process_execution', ProcessExecutionManager::class)
        ->private()
        ->args([
            service('cleverage_ui_process.repository.process_execution'),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->alias(ProcessExecutionManager::class, 'cleverage_ui_process.manager.process_execution');

    $services->set('cleverage_ui_process.manager.process_configuration', ProcessConfigurationsManager::class)
        ->private()
        ->args([
            service('cleverage_process.registry.process_configuration'),
        ]);

    $services->alias(ProcessConfigurationsManager::class, 'cleverage_ui_process.manager.process_configuration');

    $services->set('cleverage_ui_process.manager.uploaded_file', UploadedFileManager::class)
        ->private()
        ->args([
            param('cleverage_ui_process.upload_directory'),
            param('cleverage_ui_process.delete_uploaded_files'),
        ]);

    $services->set('cleverage_ui_process.stop_checker.process_execution', ProcessExecutionStopChecker::class)
        ->private()
        ->args([
            service('cleverage_ui_process.manager.process_execution'),
            service('doctrine.orm.entity_manager'),
            5,
            service('logger'),
        ])
        ->tag('cleverage_process.stop_checker')
        ->tag('monolog.logger', ['channel' => 'cleverage_process']);
};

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

use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.monolog_handler.doctrine_process', DoctrineProcessHandler::class)
        ->private()
        ->call('setEntityManager', [service('doctrine.orm.entity_manager')])
        ->call('setProcessExecutionManager', [service('cleverage_ui_process.manager.process_execution')])
        ->call('setLogger', [service('logger')->ignoreOnInvalid()])
        ->tag('kernel.reset', ['method' => 'reset'])
        ->tag('monolog.logger', ['channel' => 'cleverage_process']);

    $services->alias(DoctrineProcessHandler::class, 'cleverage_ui_process.monolog_handler.doctrine_process');

    $services->set('cleverage_ui_process.monolog_handler.process', ProcessHandler::class)
        ->private()
        ->args([
            param('kernel.logs_dir'),
            service('cleverage_ui_process.manager.process_execution'),
        ]);

    $services->alias(ProcessHandler::class, 'cleverage_ui_process.monolog_handler.process');
};

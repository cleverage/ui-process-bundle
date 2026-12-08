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

use CleverAge\UiProcessBundle\Message\CronProcessMessageHandler;
use CleverAge\UiProcessBundle\Message\ProcessExecuteHandler;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.message.cron_process_message_handler', CronProcessMessageHandler::class)
        ->private()
        ->args([
            service('messenger.default_bus'),
            service('cleverage_ui_process.repository.process_schedule'),
            service('logger'),
        ])
        ->tag('messenger.message_handler')
        ->tag('monolog.logger', ['channel' => 'scheduler']);

    $services->set('cleverage_ui_process.message.process_execute_handler', ProcessExecuteHandler::class)
        ->private()
        ->args([
            service('cleverage_process.manager.process'),
            service('cleverage_ui_process.monolog_handler.process'),
            service('cleverage_ui_process.manager.uploaded_file'),
            service('cleverage_ui_process.event_subscriber.uploaded_file'),
        ])
        ->tag('messenger.message_handler');
};

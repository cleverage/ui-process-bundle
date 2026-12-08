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

use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\Notifier\ProcessExecutionNotifier;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Removed by the extension when symfony/notifier is not installed
    $services->set('cleverage_ui_process.notifier.process_execution', ProcessExecutionNotifier::class)
        ->private()
        ->args([
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$defaultOptions' => [], // set by the extension
            '$notifier' => service('notifier')->ignoreOnInvalid(),
            '$logger' => service('logger')->ignoreOnInvalid(),
        ])
        ->tag('kernel.event_listener', ['event' => ProcessExecutionEndedEvent::class, 'method' => 'onProcessExecutionEnded'])
        ->tag('monolog.logger', ['channel' => 'cleverage_ui_process']);
};

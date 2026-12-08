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

use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\EventSubscriber\UploadedFileSubscriber;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.event_subscriber.process', ProcessEventSubscriber::class)
        ->private()
        ->args([
            service('cleverage_ui_process.monolog_handler.process'),
            service('cleverage_ui_process.monolog_handler.doctrine_process'),
            service('cleverage_ui_process.manager.process_execution'),
            service('event_dispatcher'),
        ])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.start', 'method' => 'onProcessStart'])
        // The logs are saved before the end of the process execution (success / fail)
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.end', 'method' => 'flushDoctrineLogs', 'priority' => 101])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.end', 'method' => 'success', 'priority' => 100])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.fail', 'method' => 'flushDoctrineLogs', 'priority' => 101])
        ->tag('kernel.event_listener', ['event' => 'cleverage_process.fail', 'method' => 'fail', 'priority' => 100]);

    $services->set('cleverage_ui_process.event_subscriber.uploaded_file', UploadedFileSubscriber::class)
        ->private()
        ->args([
            service('cleverage_ui_process.manager.uploaded_file'),
            // Failure transports: set by the UploadedFileSubscriberPass
        ])
        ->tag('kernel.event_listener', ['event' => WorkerMessageReceivedEvent::class, 'method' => 'onMessageReceived'])
        ->tag('kernel.event_listener', ['event' => WorkerMessageHandledEvent::class, 'method' => 'onMessageHandled'])
        ->tag('kernel.event_listener', ['event' => WorkerMessageFailedEvent::class, 'method' => 'onMessageFailed']);
};

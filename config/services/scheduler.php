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

use CleverAge\UiProcessBundle\Scheduler\CronScheduler;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.scheduler.cron', CronScheduler::class)
        ->private()
        ->args([
            service('cleverage_ui_process.repository.process_schedule'),
            service('validator'),
            service('logger'),
            service('lock.factory')->ignoreOnInvalid(),
        ])
        ->tag('scheduler.schedule_provider', ['name' => 'cron'])
        ->tag('monolog.logger', ['channel' => 'scheduler']);
};

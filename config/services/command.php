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

use CleverAge\UiProcessBundle\Command\PurgeLogsCommand;
use CleverAge\UiProcessBundle\Command\PurgeUploadedFilesCommand;
use CleverAge\UiProcessBundle\Command\UserCreateCommand;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.command.user_create', UserCreateCommand::class)
        ->private()
        ->args([
            service('validator'),
            service('security.user_password_hasher'),
            service('doctrine.orm.entity_manager'),
        ])
        ->tag('console.command');

    $services->set('cleverage_ui_process.command.purge_logs', PurgeLogsCommand::class)
        ->private()
        ->args([
            '$entityManager' => service('doctrine.orm.entity_manager'),
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$logDirectory' => param('kernel.logs_dir'),
        ])
        ->tag('console.command');

    $services->set('cleverage_ui_process.command.purge_uploaded_files', PurgeUploadedFilesCommand::class)
        ->private()
        ->args([
            '$uploadDirectory' => param('cleverage_ui_process.upload_directory'),
            '$maxDays' => param('cleverage_ui_process.uploaded_files_max_days'),
        ])
        ->tag('console.command');
};

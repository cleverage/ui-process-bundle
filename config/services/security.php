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

use CleverAge\UiProcessBundle\Security\HttpProcessExecutionAuthenticator;
use CleverAge\UiProcessBundle\Security\ProcessVoter;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.security.http_process_execution_authenticator', HttpProcessExecutionAuthenticator::class)
        ->private()
        ->args([
            service('doctrine.orm.entity_manager'),
        ]);

    $services->set('cleverage_ui_process.security.process_voter', ProcessVoter::class)
        ->private()
        ->args([
            '$accessDecisionManager' => service('security.access.decision_manager'),
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            // $permissions: set by the extension (security.permissions)
        ])
        ->tag('security.voter');
};

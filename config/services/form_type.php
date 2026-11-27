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

use CleverAge\UiProcessBundle\Form\Type\ContextFormType;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.form_type.launch', LaunchType::class)
        ->private()
        ->args([
            service('cleverage_process.registry.process_configuration'),
            service('cleverage_ui_process.manager.process_configuration'),
        ])
        ->tag('form.type');

    $services->set('cleverage_ui_process.form_type.context', ContextFormType::class)
        ->private()
        ->args([
            service('cleverage_ui_process.manager.process_configuration'),
        ])
        ->tag('form.type');
};

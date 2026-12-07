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

use CleverAge\UiProcessBundle\Validator\CronExpressionValidator;
use CleverAge\UiProcessBundle\Validator\EveryExpressionValidator;
use CleverAge\UiProcessBundle\Validator\IsValidProcessCodeValidator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.validator.cron_expression_validator', CronExpressionValidator::class)
        ->private()
        ->tag('validator.constraint_validator');

    $services->set('cleverage_ui_process.validator.every_expression_validator', EveryExpressionValidator::class)
        ->private()
        ->tag('validator.constraint_validator');

    $services->set('cleverage_ui_process.validator.is_valid_process_code', IsValidProcessCodeValidator::class)
        ->private()
        ->args([
            service('cleverage_process.registry.process_configuration'),
        ])
        ->tag('validator.constraint_validator');
};

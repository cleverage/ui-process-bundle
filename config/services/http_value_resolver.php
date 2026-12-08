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

use CleverAge\UiProcessBundle\Http\ValueResolver\HttpProcessExecuteValueResolver;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.http_value_resolver.http_process_execute', HttpProcessExecuteValueResolver::class)
        ->private()
        ->args([
            param('cleverage_ui_process.upload_directory'),
            service('serializer'),
        ])
        // Targeted value resolver: #[ValueResolver('http_process_execution')], as #[AsTargetedValueResolver]
        ->tag('controller.targeted_value_resolver', ['name' => 'http_process_execution'])
        ->tag('controller.argument_value_resolver');
};

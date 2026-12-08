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

use CleverAge\UiProcessBundle\Twig\Components\BootstrapModal;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use CleverAge\UiProcessBundle\Twig\Runtime\LogLevelExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\MD5ExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExecutionExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExtensionRuntime;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('cleverage_ui_process.twig.log_level_extension', LogLevelExtension::class)
        ->private()
        ->tag('twig.extension');

    $services->set('cleverage_ui_process.twig.md5_extension', MD5Extension::class)
        ->private()
        ->tag('twig.extension');

    $services->set('cleverage_ui_process.twig.process_execution_extension', ProcessExecutionExtension::class)
        ->private()
        ->tag('twig.extension');

    $services->set('cleverage_ui_process.twig.process_extension', ProcessExtension::class)
        ->private()
        ->tag('twig.extension');

    $services->set('cleverage_ui_process.twig.log_level_extension_runtime', LogLevelExtensionRuntime::class)
        ->private()
        ->call('setTranslator', [service('translator')])
        ->tag('twig.runtime');

    $services->set('cleverage_ui_process.twig.md5_extension_runtime', MD5ExtensionRuntime::class)
        ->private()
        ->tag('twig.runtime');

    $services->set('cleverage_ui_process.twig.process_execution_extension_runtime', ProcessExecutionExtensionRuntime::class)
        ->private()
        ->args([
            service('cleverage_ui_process.repository.process_execution'),
            service('cleverage_ui_process.manager.process_configuration'),
        ])
        ->tag('twig.runtime');

    $services->set('cleverage_ui_process.twig.process_extension_runtime', ProcessExtensionRuntime::class)
        ->private()
        ->args([
            service('cleverage_ui_process.manager.process_configuration'),
        ])
        ->tag('twig.runtime');

    $services->set('cleverage_ui_process.twig.component.bootstrap_modal', BootstrapModal::class)
        ->share(false)
        ->tag('twig.component', ['key' => 'ui:BootstrapModal', 'template' => '@CleverAgeUiProcess/components/BootstrapModal.html.twig']);
};

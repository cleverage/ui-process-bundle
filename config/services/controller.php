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

use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Process\LaunchAction;
use CleverAge\UiProcessBundle\Controller\Admin\Process\ListAction;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Security\LoginController;
use CleverAge\UiProcessBundle\Controller\Admin\Security\LogoutController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\Controller\ProcessExecuteController;
use EasyCorp\Bundle\EasyAdminBundle\Intl\IntlFormatter;
use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Psr\Container\ContainerInterface;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // The controllers extend AbstractController: its services are injected by setContainer(), with the service locator
    // of the "container.service_subscriber" tag. The "routing.controller" tag (#[Route] attribute, Symfony 7.3 or
    // later) and the "ea.admin_route_controller" tag (#[AdminRoute] attribute) are the ones of the autoconfiguration.
    $services->set(LogRecordCrudController::class)
        ->public()
        ->args([
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$requestStack' => service('request_stack'),
            '$processExecutionRepository' => service('cleverage_ui_process.repository.process_execution'),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('ea.crud_controller')
        // The configured classes of the entities, for the static getEntityFqcn()
        ->configurator([service('cleverage_ui_process.entity_classes'), 'register'])
        ->tag('container.service_subscriber');

    $services->set(LaunchAction::class)
        ->public()
        ->args([
            '$messageBus' => service('messenger.default_bus'),
            '$requestStack' => service('request_stack'),
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$adminContextProvider' => service(AdminContextProvider::class),
            '$translator' => service('translator')->ignoreOnInvalid(),
        ])
        // Argument of the action
        ->bind('$uploadDirectory', param('cleverage_ui_process.upload_directory'))
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('routing.controller')
        ->tag('container.service_subscriber');

    $services->set(ListAction::class)
        ->public()
        ->args([
            '$intlFormatter' => service(IntlFormatter::class),
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$adminContextProvider' => service(AdminContextProvider::class),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('routing.controller')
        ->tag('container.service_subscriber');

    $services->set(ProcessDashboardController::class)
        ->public()
        ->args([
            '$localeSwitcher' => service('translation.locale_switcher'),
            '$packages' => service('assets.packages'),
            // $logoPath: set by the extension (design.logo_path)
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('ea.dashboard_controller')
        ->tag('container.service_subscriber');

    $services->set(ProcessExecutionCrudController::class)
        ->public()
        ->args([
            '$processExecutionRepository' => service('cleverage_ui_process.repository.process_execution'),
            '$logDirectory' => param('kernel.logs_dir'),
            // $staleAfter: set by the extension (process_execution.stale_after)
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('ea.admin_route_controller')
        ->tag('ea.crud_controller')
        // The configured classes of the entities, for the static getEntityFqcn()
        ->configurator([service('cleverage_ui_process.entity_classes'), 'register'])
        ->tag('container.service_subscriber');

    $services->set(ProcessScheduleCrudController::class)
        ->public()
        ->args([
            '$processConfigurationsManager' => service('cleverage_ui_process.manager.process_configuration'),
            '$validator' => service('validator'),
            '$processScheduleRepository' => service('cleverage_ui_process.repository.process_schedule'),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('ea.crud_controller')
        // The configured classes of the entities, for the static getEntityFqcn()
        ->configurator([service('cleverage_ui_process.entity_classes'), 'register'])
        ->tag('container.service_subscriber');

    $services->set(LoginController::class)
        ->public()
        ->args([
            '$csrfTokenManager' => service('security.csrf.token_manager')->nullOnInvalid(),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        // With the service of the argument of the action
        ->tag('controller.service_arguments', ['action' => '__invoke', 'argument' => 'authenticationUtils', 'id' => 'security.authentication_utils'])
        ->tag('routing.controller')
        ->tag('container.service_subscriber');

    $services->set(LogoutController::class)
        ->public()
        ->args([
            '$security' => service('security.helper'),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('routing.controller')
        ->tag('container.service_subscriber');

    $services->set(UserCrudController::class)
        ->public()
        ->args([
            // $roles: set by the extension (security.roles)
            '$adminUrlGenerator' => service(AdminUrlGenerator::class),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('ea.admin_route_controller')
        ->tag('ea.crud_controller')
        // The configured classes of the entities, for the static getEntityFqcn()
        ->configurator([service('cleverage_ui_process.entity_classes'), 'register'])
        ->tag('container.service_subscriber');

    $services->set(ProcessExecuteController::class)
        ->public()
        ->args([
            '$validator' => service('validator'),
            '$bus' => service('messenger.default_bus'),
            '$processManager' => service('cleverage_process.manager.process'),
            '$processExecutionManager' => service('cleverage_ui_process.manager.process_execution'),
            '$uploadedFileManager' => service('cleverage_ui_process.manager.uploaded_file'),
        ])
        ->call('setContainer', [service(ContainerInterface::class)])
        ->tag('controller.service_arguments')
        ->tag('routing.controller')
        ->tag('container.service_subscriber');
};

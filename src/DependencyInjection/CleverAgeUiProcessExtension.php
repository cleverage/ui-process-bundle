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

namespace CleverAge\UiProcessBundle\DependencyInjection;

use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use Monolog\Level;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Notifier\NotifierInterface;

/**
 * @internal
 */
final class CleverAgeUiProcessExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $this->findServices($container, __DIR__.'/../../config/services');

        $configuration = $this->getConfiguration($configs, $container);
        /** @var array{
         *     security: array{roles: list<string>, configure_firewall: bool},
         *     logs: array{store_in_database: bool, database_level: string, file_level: string, report_increment_level: string, database_max_days: ?int, file_max_days: ?int},
         *     design: array{logo_path: string},
         *     notification: array{enabled: bool, ...},
         *     process_execution: array{heartbeat_interval: int, stale_after: int, entity_manager: ?string},
         * } $config
         */
        $config = $this->processConfiguration($configuration, $configs);
        $this->validateLogLevels($config['logs'], $container);

        $container->getDefinition(UserCrudController::class)
            ->setArgument('$roles', array_combine($config['security']['roles'], $config['security']['roles']));

        $container->getDefinition('cleverage_ui_process.monolog_handler.process')
            ->setArgument('$level', $config['logs']['file_level'])
            ->addMethodCall('setReportIncrementLevel', [$config['logs']['report_increment_level']])
        ;
        $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')
            ->setArgument('$level', $config['logs']['database_level'])
            ->addMethodCall('setReportIncrementLevel', [$config['logs']['report_increment_level']])
            ->addMethodCall('setWriteRightAwayInterval', [$config['process_execution']['heartbeat_interval']]);
        if (!$config['logs']['store_in_database']) {
            $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')
                ->addMethodCall('disable');
        }
        $container->getDefinition('cleverage_ui_process.command.purge_logs')
            ->setArgument('$databaseMaxDays', $config['logs']['database_max_days'])
            ->setArgument('$fileMaxDays', $config['logs']['file_max_days']);

        $container->getDefinition(ProcessDashboardController::class)
            ->setArgument('$logoPath', $config['design']['logo_path']);

        $container->getDefinition('cleverage_ui_process.stop_checker.process_execution')
            ->replaceArgument(2, $config['process_execution']['heartbeat_interval']);
        $container->getDefinition(ProcessExecutionCrudController::class)
            ->setArgument('$staleAfter', $config['process_execution']['stale_after']);
        if (null !== $config['process_execution']['entity_manager']) {
            $this->configureEntityManager($container, $config['process_execution']['entity_manager']);
        }

        if (interface_exists(NotifierInterface::class)) {
            $container->getDefinition('cleverage_ui_process.notifier.process_execution')
                ->setArgument('$defaultOptions', $config['notification']);
        } else {
            if ($config['notification']['enabled']) {
                throw new LogicException('The notification of the process executions requires symfony/notifier: run "composer require symfony/notifier".');
            }
            $container->removeDefinition('cleverage_ui_process.notifier.process_execution');
        }
    }

    /**
     * The process executions, their logs and their heartbeat are written with the given entity manager, instead of the
     * default one, shared with the process tasks.
     */
    private function configureEntityManager(ContainerBuilder $container, string $name): void
    {
        $entityManager = new Reference(\sprintf('doctrine.orm.%s_entity_manager', $name));
        $container->getDefinition('cleverage_ui_process.repository.process_execution')
            ->replaceArgument(0, $entityManager)
            ->setArgument(2, $name);
        $handler = $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process');
        $calls = [];
        /** @var list<array{0: string, 1: array<mixed>, 2?: bool}> $methodCalls */
        $methodCalls = $handler->getMethodCalls();
        foreach ($methodCalls as $call) {
            $calls[] = 'setEntityManager' === $call[0] ? ['setEntityManager', [$entityManager]] : $call;
        }
        $handler->setMethodCalls($calls);
        $container->getDefinition('cleverage_ui_process.stop_checker.process_execution')
            ->replaceArgument(1, $entityManager);
    }

    /**
     * The log levels are validated here instead of in the configuration tree, so that environment variables are
     * still allowed: an environment variable is only resolved at runtime (its value is then validated by Monolog).
     *
     * @param array{database_level: mixed, file_level: mixed, report_increment_level: mixed, ...} $logs
     */
    private function validateLogLevels(array $logs, ContainerBuilder $container): void
    {
        $levels = [
            // Logger::toMonologLevel() of the handlers: a level name (case-insensitive) or value
            'database_level' => true,
            'file_level' => true,
            // Level::fromName() of ProcessHandler::setReportIncrementLevel(): a level name (case-insensitive)
            'report_increment_level' => false,
        ];
        foreach ($levels as $option => $valueAllowed) {
            $level = $logs[$option];
            $usedEnvs = [];
            $container->resolveEnvPlaceholders($level, null, $usedEnvs);
            if ([] !== $usedEnvs) {
                continue;
            }
            if ($valueAllowed && (\is_int($level) || (\is_string($level) && is_numeric($level)))) {
                $valid = Level::tryFrom((int) $level) instanceof Level;
            } else {
                $valid = \is_string($level) && \in_array(strtoupper($level), Level::NAMES, true);
            }
            if (!$valid) {
                throw new InvalidConfigurationException(\sprintf('Invalid configuration for path "%s.logs.%s": invalid Monolog level %s, use one of: %s.', $this->getAlias(), $option, json_encode($level), implode(', ', Level::NAMES)));
            }
        }
    }

    /**
     * The default log levels depend on the kernel environment, so the configuration cannot be instantiated without it
     * by the parent method (used by config:dump-reference, debug:config and the PHP config builders).
     *
     * @param array<mixed> $config
     */
    #[\Override]
    public function getConfiguration(array $config, ContainerBuilder $container): Configuration
    {
        /** @var string $env */
        $env = $container->getParameter('kernel.environment');

        return new Configuration($env);
    }

    /**
     * Configure the other bundles: Monolog handlers, migrations path, AssetMapper path, Messenger transport and security.
     *
     * The Messenger configuration is prepended (the application configuration wins). The other ones are appended, so
     * they override the application configuration: in particular the security one replaces the provider, login form and
     * logout of the application "main" firewall, unless the "security.configure_firewall" option is false.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('monolog')) {
            $this->configureMonolog($container);
        }
        if ($container->hasExtension('doctrine_migrations')) {
            $container->loadFromExtension(
                'doctrine_migrations',
                [
                    'migrations_paths' => ['CleverAge\UiProcessBundle\Migrations' => __DIR__.'/../Migrations'],
                ]
            );
        }
        $container->prependExtensionConfig(
            'framework',
            [
                // The JavaScript of the bundle (htmx, reload of the context of the schedules), served by AssetMapper
                'asset_mapper' => [
                    'paths' => [\dirname(__DIR__, 2).'/assets' => 'cleverage/ui-process-bundle'],
                ],
                'messenger' => [
                    'transport' => [
                        [
                            'name' => 'execute_process',
                            'dsn' => 'doctrine://default',
                            'retry_strategy' => ['max_retries' => 0],
                        ],
                    ],
                    'routing' => [
                        ProcessExecuteMessage::class => 'execute_process',
                    ],
                ],
            ]
        );
        if ($container->hasExtension('security') && $this->isFirewallConfigured($container)) {
            $this->configureSecurity($container);
        }
    }

    /**
     * The "security.configure_firewall" option, read before the bundle configuration is processed: the last value
     * defined wins, as when it is processed.
     */
    private function isFirewallConfigured(ContainerBuilder $container): bool
    {
        $configureFirewall = true;
        foreach ($container->getExtensionConfig($this->getAlias()) as $config) {
            if (!\is_array($config) || !\is_array($config['security'] ?? null) || !\array_key_exists('configure_firewall', $config['security'])) {
                continue;
            }
            $configureFirewall = $config['security']['configure_firewall'];
            if (!\is_bool($configureFirewall)) {
                throw new InvalidConfigurationException(\sprintf('The "%s.security.configure_firewall" option must be a boolean, "%s" given: parameters and environment variables are not supported, as it is read before they are resolved.', $this->getAlias(), get_debug_type($configureFirewall)));
            }
        }

        return $configureFirewall;
    }

    private function configureMonolog(ContainerBuilder $container): void
    {
        $container->loadFromExtension(
            'monolog',
            [
                'handlers' => [
                    'pb_ui_file' => [
                        'type' => 'service',
                        'id' => 'cleverage_ui_process.monolog_handler.process',
                    ],
                    'pb_ui_orm' => [
                        'type' => 'service',
                        'id' => 'cleverage_ui_process.monolog_handler.doctrine_process',
                    ],
                    'pb_ui_file_filter' => [
                        'type' => 'filter',
                        'handler' => 'pb_ui_file',
                        'channels' => ['cleverage_process', 'cleverage_process_task'],
                    ],
                    'pb_ui_orm_filter' => [
                        'type' => 'filter',
                        'handler' => 'pb_ui_orm',
                        'channels' => ['cleverage_process', 'cleverage_process_task'],
                    ],
                ],
            ]
        );
    }

    private function configureSecurity(ContainerBuilder $container): void
    {
        $firewall = [
            'provider' => 'process_user_provider',
            'custom_authenticator' => ['cleverage_ui_process.security.http_process_execution_authenticator'],
            'form_login' => [
                'login_path' => 'cleverage_ui_process_login',
                'check_path' => 'cleverage_ui_process_login',
            ],
            // Not prepended: a prepended firewall would be the first definition of the "firewalls" node, the other
            // firewalls of the application (e.g. "dev") could no longer be declared. Merged after the application
            // configuration, it keeps its settings (max_attempts, interval...), but would enable it again when the
            // application disables it
            'login_throttling' => [],
            'logout' => [
                'path' => 'cleverage_ui_process_logout',
                'target' => 'cleverage_ui_process_login',
                'clear_site_data' => '*',
            ],
        ];
        if ($this->isLoginThrottlingDisabled($container)) {
            unset($firewall['login_throttling']);
        }

        $container->loadFromExtension(
            'security',
            [
                'providers' => [
                    'process_user_provider' => [
                        'entity' => [
                            'class' => User::class,
                            'property' => 'email',
                        ],
                    ],
                ],
                'firewalls' => [
                    'main' => $firewall,
                ],
            ]
        );
    }

    /**
     * Whether the application disables the login throttling of its "main" firewall ("login_throttling: false"): the
     * last value defined wins, as when the security configuration is processed. A null value ("login_throttling: ~")
     * enables it with the default settings. Only a literal false is recognized: parameters are not resolved yet.
     */
    private function isLoginThrottlingDisabled(ContainerBuilder $container): bool
    {
        $disabled = false;
        foreach ($container->getExtensionConfig('security') as $config) {
            $firewall = \is_array($config) && \is_array($config['firewalls'] ?? null) ? ($config['firewalls']['main'] ?? null) : null;
            if (!\is_array($firewall)) {
                continue;
            }
            // "login-throttling" is normalized to "login_throttling", unless both are defined
            foreach (['login_throttling', 'login-throttling'] as $key) {
                if (\array_key_exists($key, $firewall)) {
                    $disabled = false === $firewall[$key];
                    break;
                }
            }
        }

        return $disabled;
    }

    /**
     * Import the service definition files of a directory into the container.
     */
    protected function findServices(ContainerBuilder $container, string $path, string $extension = 'yaml'): void
    {
        $loader = new YamlFileLoader($container, new FileLocator($path));
        $loader->import('*.'.$extension, 'glob');
    }
}

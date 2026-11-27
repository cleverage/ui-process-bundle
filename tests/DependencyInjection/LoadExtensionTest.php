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

namespace CleverAge\UiProcessBundle\Tests\DependencyInjection;

use CleverAge\ProcessBundle\Event\ProcessEvent;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\UserInterface;
use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Tests\App\ConstructorEntity\OverridingTypeConstructorLogRecord;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\ParameterBag\EnvPlaceholderParameterBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;

#[CoversClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(ProcessExecutionManager::class)]
class LoadExtensionTest extends TestCase
{
    public function testEveryServiceDefinitionFileIsLoaded(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        $files = glob(\dirname(__DIR__, 2).'/config/services/*.php');
        self::assertIsArray($files);
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            // The services and parameters of the file alone
            $fileContainer = new ContainerBuilder();
            (new PhpFileLoader($fileContainer, new FileLocator(\dirname($file))))->load(basename($file));
            $ids = [...array_keys($fileContainer->getDefinitions()), ...array_keys($fileContainer->getAliases())];
            $ids = array_diff($ids, ['service_container', ContainerInterface::class, PsrContainerInterface::class]);
            $parameters = array_keys($fileContainer->getParameterBag()->all());
            self::assertNotEmpty([...$ids, ...$parameters], basename($file));
            foreach ($ids as $id) {
                self::assertTrue($container->has($id), \sprintf('Service "%s" of %s is not registered', $id, basename($file)));
            }
            foreach ($parameters as $parameter) {
                self::assertTrue($container->hasParameter($parameter), \sprintf('Parameter "%s" of %s is not registered', $parameter, basename($file)));
            }
        }
    }

    public function testServicesAreDefinedExplicitly(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        // Neither autowiring nor autoconfiguration (Symfony best practices for bundles)
        foreach ($container->getDefinitions() as $id => $definition) {
            if (!str_starts_with((string) $definition->getClass(), 'CleverAge\\UiProcessBundle\\')) {
                continue;
            }
            self::assertFalse($definition->isAutowired(), \sprintf('Service "%s" is autowired', $id));
            self::assertFalse($definition->isAutoconfigured(), \sprintf('Service "%s" is autoconfigured', $id));
        }

        // The targeted value resolver of the HTTP API (#[AsTargetedValueResolver])
        $resolver = $container->getDefinition('cleverage_ui_process.http_value_resolver.http_process_execute');
        self::assertSame([['name' => 'http_process_execution']], $resolver->getTag('controller.targeted_value_resolver'));
        self::assertTrue($resolver->hasTag('controller.argument_value_resolver'));
    }

    public function testEventListeners(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        self::assertSame([
            ['event' => ProcessEvent::EVENT_PROCESS_STARTED, 'method' => 'onProcessStart'],
            // The logs are saved before the end of the process execution
            ['event' => ProcessEvent::EVENT_PROCESS_ENDED, 'method' => 'flushDoctrineLogs', 'priority' => 101],
            ['event' => ProcessEvent::EVENT_PROCESS_ENDED, 'method' => 'success', 'priority' => 100],
            ['event' => ProcessEvent::EVENT_PROCESS_FAILED, 'method' => 'flushDoctrineLogs', 'priority' => 101],
            ['event' => ProcessEvent::EVENT_PROCESS_FAILED, 'method' => 'fail', 'priority' => 100],
        ], $container->getDefinition('cleverage_ui_process.event_subscriber.process')->getTag('kernel.event_listener'));
        self::assertSame([
            ['event' => WorkerMessageReceivedEvent::class, 'method' => 'onMessageReceived'],
            ['event' => WorkerMessageHandledEvent::class, 'method' => 'onMessageHandled'],
            ['event' => WorkerMessageFailedEvent::class, 'method' => 'onMessageFailed'],
        ], $container->getDefinition('cleverage_ui_process.event_subscriber.uploaded_file')->getTag('kernel.event_listener'));
        self::assertSame([
            ['event' => ProcessExecutionEndedEvent::class, 'method' => 'onProcessExecutionEnded'],
        ], $container->getDefinition('cleverage_ui_process.notifier.process_execution')->getTag('kernel.event_listener'));
    }

    public function testEveryControllerIsRegistered(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        $files = array_merge(...array_map(
            static fn (string $pattern): array => glob($pattern) ?: [],
            [\dirname(__DIR__, 2).'/src/Controller/*.php', \dirname(__DIR__, 2).'/src/Controller/*/*.php', \dirname(__DIR__, 2).'/src/Controller/*/*/*.php']
        ));
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $class = 'CleverAge\\UiProcessBundle\\Controller\\'.str_replace('/', '\\', substr($file, \strlen(\dirname(__DIR__, 2).'/src/Controller/'), -4));
            self::assertTrue($container->hasDefinition($class), \sprintf('Controller "%s" is not registered', $class));
            $definition = $container->getDefinition($class);
            self::assertTrue($definition->isPublic());
            self::assertTrue($definition->hasTag('controller.service_arguments'));
            // Services of AbstractController
            self::assertTrue($definition->hasTag('container.service_subscriber'));
            self::assertTrue($definition->hasMethodCall('setContainer'));
        }
    }

    /**
     * The Monolog handlers of the bundle depend on the process execution manager, created when the kernel boots: the
     * repository must not load the metadata of the entity then (DoctrineMetadataCacheWarmer fails in prod).
     */
    public function testTheProcessExecutionRepositoryIsLazy(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);
        self::assertTrue($container->getDefinition('cleverage_ui_process.repository.process_execution')->isLazy());

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getClassMetadata');
        $container->set('doctrine.orm.entity_manager', $entityManager);
        $container->set('doctrine', $this->createStub(ManagerRegistry::class));

        self::assertInstanceOf(ProcessExecutionManager::class, $container->get('cleverage_ui_process.manager.process_execution'));
    }

    public function testLoadWithDefaultConfiguration(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        // Services of every config/services/*.php file are loaded
        self::assertTrue($container->hasDefinition('cleverage_ui_process.manager.process_execution'));
        // Stateful services, reset between two messages of a worker
        self::assertSame([['method' => 'reset']], $container->getDefinition('cleverage_ui_process.manager.process_execution')->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')->getTag('kernel.reset'));
        self::assertSame('%kernel.project_dir%/var/storage/uploads', $container->getParameter('cleverage_ui_process.upload_directory'));
        self::assertFalse($container->hasParameter('upload_directory'));

        self::assertSame(
            ['ROLE_ADMIN' => 'ROLE_ADMIN'],
            $container->getDefinition(UserCrudController::class)->getArgument('$roles')
        );

        $fileHandler = $container->getDefinition('cleverage_ui_process.monolog_handler.process');
        self::assertSame('Info', $fileHandler->getArgument('$level'));
        self::assertSame([['setReportIncrementLevel', ['Warning']]], $fileHandler->getMethodCalls());

        $databaseHandler = $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process');
        self::assertSame('Info', $databaseHandler->getArgument('$level'));
        self::assertFalse($databaseHandler->hasMethodCall('disable'));
        // The log records counted in the report are written right away
        self::assertContains(['setReportIncrementLevel', ['Warning']], $databaseHandler->getMethodCalls());
        // Below the Error level, at most every heartbeat interval
        self::assertContains(['setWriteRightAwayInterval', [5]], $databaseHandler->getMethodCalls());
        // The default entity manager, shared with the process tasks
        self::assertEquals(
            [new Reference('doctrine.orm.entity_manager'), new Reference('doctrine')],
            $container->getDefinition('cleverage_ui_process.repository.process_execution')->getArguments()
        );
        // Failures to store the logs reported on the channel of the process logs (logger set by the MonologBundle)
        self::assertTrue($databaseHandler->hasMethodCall('setLogger'));
        self::assertSame([['channel' => 'cleverage_process']], $databaseHandler->getTag('monolog.logger'));

        $purgeLogsCommand = $container->getDefinition('cleverage_ui_process.command.purge_logs');
        self::assertNull($purgeLogsCommand->getArgument('$databaseMaxDays'));
        self::assertNull($purgeLogsCommand->getArgument('$fileMaxDays'));
        // Files left in the upload directory kept by default
        self::assertNull($container->getParameter('cleverage_ui_process.uploaded_files_max_days'));
        $purgeUploadedFilesCommand = $container->getDefinition('cleverage_ui_process.command.purge_uploaded_files');
        self::assertSame('%cleverage_ui_process.upload_directory%', $purgeUploadedFilesCommand->getArgument('$uploadDirectory'));
        self::assertSame('%cleverage_ui_process.uploaded_files_max_days%', $purgeUploadedFilesCommand->getArgument('$maxDays'));
        self::assertTrue($purgeUploadedFilesCommand->hasTag('console.command'));

        self::assertSame(
            'bundles/cleverageuiprocess/logo.jpg',
            $container->getDefinition(ProcessDashboardController::class)->getArgument('$logoPath')
        );

        $stopChecker = $container->getDefinition('cleverage_ui_process.stop_checker.process_execution');
        self::assertSame(5, $stopChecker->getArgument(2));
        self::assertTrue($stopChecker->hasTag('cleverage_process.stop_checker'));
        self::assertSame(900, $container->getDefinition(ProcessExecutionCrudController::class)->getArgument('$staleAfter'));

        // symfony/notifier is installed (dev dependency)
        self::assertSame(
            ['enabled' => false, 'statuses' => ['failed', 'finish_with_report'], 'channels' => [], 'recipients' => []],
            $container->getDefinition('cleverage_ui_process.notifier.process_execution')->getArgument('$defaultOptions')
        );
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function provideAutowiringAliases(): iterable
    {
        yield 'process execution manager' => [ProcessExecutionManager::class, 'cleverage_ui_process.manager.process_execution'];
        yield 'process configurations manager' => [ProcessConfigurationsManager::class, 'cleverage_ui_process.manager.process_configuration'];
        yield 'process execution repository' => [ProcessExecutionRepository::class, 'cleverage_ui_process.repository.process_execution'];
        yield 'process schedule repository' => [ProcessScheduleRepository::class, 'cleverage_ui_process.repository.process_schedule'];
        yield 'process handler' => [ProcessHandler::class, 'cleverage_ui_process.monolog_handler.process'];
        yield 'doctrine process handler' => [DoctrineProcessHandler::class, 'cleverage_ui_process.monolog_handler.doctrine_process'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideAutowiringAliases')]
    public function testServiceCanBeAutowired(string $class, string $id): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([], $container);

        // Private alias named after the class of the service
        $alias = $container->getAlias($class);
        self::assertSame($id, (string) $alias);
        self::assertFalse($alias->isPublic());
        self::assertSame($class, $container->getDefinition($id)->getClass());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideInvalidLogLevels(): iterable
    {
        yield 'unknown name' => ['database_level', 'Verbose'];
        yield 'unknown value' => ['file_level', 150];
        yield 'not a level' => ['file_level', true];
        yield 'empty' => ['file_level', ''];
        yield 'report increment level value' => ['report_increment_level', 300];
        yield 'unknown report increment level' => ['report_increment_level', 'Loud'];
    }

    #[DataProvider('provideInvalidLogLevels')]
    public function testInvalidLogLevel(string $option, mixed $level): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('Invalid configuration for path "cleverage_ui_process.logs.%s": invalid Monolog level %s, use one of: DEBUG, INFO, NOTICE, WARNING, ERROR, CRITICAL, ALERT, EMERGENCY.', $option, json_encode($level)));

        ExtensionLoader::load([['logs' => [$option => $level]]], $this->createContainer('prod'));
    }

    /**
     * @return iterable<string, array{string, int|string}>
     */
    public static function provideValidLogLevels(): iterable
    {
        yield 'name' => ['database_level', 'Error'];
        yield 'lower case name' => ['file_level', 'error'];
        yield 'value' => ['file_level', 400];
        yield 'numeric string' => ['database_level', '400'];
        yield 'report increment level, upper case name' => ['report_increment_level', 'ERROR'];
    }

    /**
     * A constructor typed with an overriding entity must accept the configured class of this entity, passed by the
     * bundle.
     */
    public function testEntityConstructorTypedWithAnotherClassThanTheConfiguredOne(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('Invalid configuration for path "cleverage_ui_process.entities.log_record.class": the argument #2 ($processExecution) of the constructor of "%s" (%s) must accept the configured class of "%s" (option "cleverage_ui_process.entities.process_execution.class"), "%s"', OverridingTypeConstructorLogRecord::class, TestProcessExecution::class, ProcessExecution::class, ProcessExecution::class));

        ExtensionLoader::load([['entities' => ['log_record' => ['class' => OverridingTypeConstructorLogRecord::class]]]], $this->createContainer('prod'));
    }

    public function testEntityConstructorTypedWithTheConfiguredClass(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([['entities' => [
            'process_execution' => ['class' => TestProcessExecution::class],
            'log_record' => ['class' => OverridingTypeConstructorLogRecord::class],
        ]]], $container);

        self::assertSame(OverridingTypeConstructorLogRecord::class, $container->getParameter('cleverage_ui_process.entities')[LogRecord::class] ?? null);
    }

    #[DataProvider('provideValidLogLevels')]
    public function testValidLogLevel(string $option, int|string $level): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([['logs' => [$option => $level]]], $container);

        // Passed as is to the handlers
        $fileHandler = $container->getDefinition('cleverage_ui_process.monolog_handler.process');
        $configured = match ($option) {
            'database_level' => $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')->getArgument('$level'),
            'file_level' => $fileHandler->getArgument('$level'),
            default => $fileHandler->getMethodCalls(),
        };
        self::assertSame('report_increment_level' === $option ? [['setReportIncrementLevel', [$level]]] : $level, $configured);
    }

    /**
     * Environment variables are resolved at runtime: not validated when the container is compiled.
     */
    public function testLogLevelFromAnEnvironmentVariable(): void
    {
        $container = $this->createContainer('prod', new EnvPlaceholderParameterBag());
        $placeholder = $container->getParameterBag()->get('env(UI_LOG_LEVEL)');
        self::assertIsString($placeholder);

        ExtensionLoader::load([['logs' => ['file_level' => $placeholder, 'report_increment_level' => $placeholder]]], $container);

        self::assertSame($placeholder, $container->getDefinition('cleverage_ui_process.monolog_handler.process')->getArgument('$level'));
    }

    /**
     * The default log levels depend on the kernel environment: null in the configuration tree, resolved when loading.
     */
    public function testNullLogLevelsUseTheDefaultOfTheEnvironment(): void
    {
        $container = $this->createContainer('dev');
        ExtensionLoader::load([['logs' => ['database_level' => null, 'file_level' => 'Notice']]], $container);

        self::assertSame('Notice', $container->getDefinition('cleverage_ui_process.monolog_handler.process')->getArgument('$level'));
        self::assertSame('Debug', $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')->getArgument('$level'));
    }

    public function testLoadWithNotificationConfiguration(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([
            ['notification' => ['enabled' => true, 'statuses' => ['finish'], 'channels' => ['chat/slack']]],
        ], $container);

        self::assertSame(
            ['enabled' => true, 'statuses' => ['finish'], 'channels' => ['chat/slack'], 'recipients' => []],
            $container->getDefinition('cleverage_ui_process.notifier.process_execution')->getArgument('$defaultOptions')
        );
    }

    public function testLoadWithDefaultConfigurationInDevEnvironment(): void
    {
        $container = $this->createContainer('dev');
        ExtensionLoader::load([], $container);

        self::assertSame(
            'Debug',
            $container->getDefinition('cleverage_ui_process.monolog_handler.process')->getArgument('$level')
        );
        self::assertSame(
            'Debug',
            $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')->getArgument('$level')
        );
    }

    public function testLoadWithCustomConfiguration(): void
    {
        $container = $this->createContainer('prod');
        ExtensionLoader::load([
            [
                'security' => ['roles' => ['ROLE_ADMIN', 'ROLE_OPERATOR']],
                'logs' => [
                    'store_in_database' => false,
                    'database_level' => 'Error',
                    'file_level' => 'Notice',
                    'report_increment_level' => 'Critical',
                    'database_max_days' => 30,
                    'file_max_days' => 180,
                ],
                'design' => ['logo_path' => 'images/my-logo.png'],
                'process_execution' => ['heartbeat_interval' => 10, 'stale_after' => 3600, 'entity_manager' => 'process_ui'],
            ],
        ], $container);

        self::assertSame(
            ['ROLE_ADMIN' => 'ROLE_ADMIN', 'ROLE_OPERATOR' => 'ROLE_OPERATOR'],
            $container->getDefinition(UserCrudController::class)->getArgument('$roles')
        );

        $fileHandler = $container->getDefinition('cleverage_ui_process.monolog_handler.process');
        self::assertSame('Notice', $fileHandler->getArgument('$level'));
        self::assertSame([['setReportIncrementLevel', ['Critical']]], $fileHandler->getMethodCalls());

        $databaseHandler = $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process');
        self::assertSame('Error', $databaseHandler->getArgument('$level'));
        self::assertTrue($databaseHandler->hasMethodCall('disable'));
        $calls = $databaseHandler->getMethodCalls();
        self::assertContains(['setReportIncrementLevel', ['Critical']], $calls);
        self::assertContains(['setWriteRightAwayInterval', [10]], $calls);
        self::assertSame(['disable', []], array_last($calls));

        $purgeLogsCommand = $container->getDefinition('cleverage_ui_process.command.purge_logs');
        self::assertSame(30, $purgeLogsCommand->getArgument('$databaseMaxDays'));
        self::assertSame(180, $purgeLogsCommand->getArgument('$fileMaxDays'));

        self::assertSame(
            'images/my-logo.png',
            $container->getDefinition(ProcessDashboardController::class)->getArgument('$logoPath')
        );

        self::assertSame(10, $container->getDefinition('cleverage_ui_process.stop_checker.process_execution')->getArgument(2));
        self::assertSame(3600, $container->getDefinition(ProcessExecutionCrudController::class)->getArgument('$staleAfter'));

        // The process executions, their logs and their heartbeat are written with the "process_ui" entity manager
        $repository = $container->getDefinition('cleverage_ui_process.repository.process_execution');
        self::assertEquals(new Reference('doctrine.orm.process_ui_entity_manager'), $repository->getArgument(0));
        self::assertSame('process_ui', $repository->getArgument(2));
        self::assertEquals(['setEntityManager', [new Reference('doctrine.orm.process_ui_entity_manager')]], $calls[0]);
        self::assertEquals(
            new Reference('doctrine.orm.process_ui_entity_manager'),
            $container->getDefinition('cleverage_ui_process.stop_checker.process_execution')->getArgument(1)
        );
    }

    public function testPrepend(): void
    {
        $container = $this->createContainer('prod');
        foreach (['monolog', 'doctrine_migrations', 'security'] as $alias) {
            $container->registerExtension($this->createExtension($alias));
        }

        ExtensionLoader::prepend($container);

        $monolog = $this->getExtensionConfig($container, 'monolog');
        self::assertCount(1, $monolog);
        self::assertSame(
            [
                'pb_ui_file' => ['type' => 'service', 'id' => 'cleverage_ui_process.monolog_handler.process'],
                'pb_ui_orm' => ['type' => 'service', 'id' => 'cleverage_ui_process.monolog_handler.doctrine_process'],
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
            $monolog[0]['handlers']
        );

        $migrations = $this->getExtensionConfig($container, 'doctrine_migrations');
        self::assertCount(1, $migrations);
        $paths = $migrations[0]['migrations_paths'];
        self::assertIsArray($paths);
        self::assertSame(['CleverAge\UiProcessBundle\Migrations'], array_keys($paths));
        self::assertIsString($paths['CleverAge\UiProcessBundle\Migrations']);
        self::assertSame(
            realpath(__DIR__.'/../../src/Migrations'),
            realpath($paths['CleverAge\UiProcessBundle\Migrations'])
        );

        self::assertSame(
            [
                [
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
                        'routing' => [ProcessExecuteMessage::class => 'execute_process'],
                    ],
                ],
            ],
            $this->getExtensionConfig($container, 'framework')
        );

        $security = $this->getExtensionConfig($container, 'security');
        // Only appended: a prepended firewall would prevent the application from declaring its other firewalls
        self::assertCount(1, $security);
        self::assertSame(
            ['process_user_provider' => ['entity' => ['class' => UserInterface::class, 'property' => 'email']]],
            $security[0]['providers']
        );
        self::assertSame(
            [
                'main' => [
                    'provider' => 'process_user_provider',
                    'custom_authenticator' => ['cleverage_ui_process.security.http_process_execution_authenticator'],
                    'form_login' => ['login_path' => 'cleverage_ui_process_login', 'check_path' => 'cleverage_ui_process_login', 'enable_csrf' => true],
                    'login_throttling' => [],
                    'logout' => ['path' => 'cleverage_ui_process_logout', 'target' => 'cleverage_ui_process_login', 'clear_site_data' => '*', 'enable_csrf' => true],
                ],
            ],
            $security[0]['firewalls']
        );
    }

    public function testPrependWithoutFirewallConfiguration(): void
    {
        $container = $this->createContainer('prod');
        foreach (['monolog', 'doctrine_migrations', 'security'] as $alias) {
            $container->registerExtension($this->createExtension($alias));
        }
        $container->loadFromExtension('security', ['firewalls' => ['main' => ['provider' => 'app_users']]]);
        $container->registerExtension((new CleverAgeUiProcessBundle())->getContainerExtension());
        $container->loadFromExtension('cleverage_ui_process', ['security' => ['configure_firewall' => true]]);
        $container->loadFromExtension('cleverage_ui_process', ['security' => ['configure_firewall' => false]]);

        ExtensionLoader::prepend($container);

        // Only the application configuration: the last "configure_firewall" value wins
        self::assertSame(
            [['firewalls' => ['main' => ['provider' => 'app_users']]]],
            $this->getExtensionConfig($container, 'security')
        );
        self::assertCount(1, $this->getExtensionConfig($container, 'monolog'));
        self::assertCount(1, $this->getExtensionConfig($container, 'doctrine_migrations'));
    }

    /**
     * @return iterable<string, array{list<mixed>, bool}>
     */
    public static function provideApplicationLoginThrottling(): iterable
    {
        yield 'not configured' => [[], true];
        yield 'disabled' => [[false], false];
        // "~" enables it with the default settings
        yield 'null' => [[null], true];
        yield 'settings' => [[['max_attempts' => 3]], true];
        yield 'disabled, then enabled' => [[false, ['max_attempts' => 3]], true];
        yield 'enabled, then disabled' => [[['max_attempts' => 3], false], false];
        // Normalized to "login_throttling" by the Config component, e.g. in XML
        yield 'disabled with a dash' => [[['login-throttling' => false]], false];
        yield 'enabled with a dash' => [[['login-throttling' => null]], true];
        yield 'both keys: the underscore one wins' => [[['login_throttling' => null, 'login-throttling' => false]], true];
        // Not resolved before the security configuration is processed
        yield 'parameter' => [['%throttle%'], true];
    }

    /**
     * @param list<mixed> $applicationValues "login_throttling" values of the application "main" firewall
     */
    #[DataProvider('provideApplicationLoginThrottling')]
    public function testPrependLoginThrottling(array $applicationValues, bool $enabled): void
    {
        $container = $this->createContainer('prod');
        $container->registerExtension($this->createExtension('security'));
        $container->loadFromExtension('security', ['firewalls' => ['dev' => ['security' => false]]]);
        foreach ($applicationValues as $value) {
            // A whole firewall configuration (to test the keys) or the "login_throttling" value
            $firewall = \is_array($value) && [] !== array_intersect(['login_throttling', 'login-throttling'], array_keys($value)) ? $value : ['login_throttling' => $value];
            $container->loadFromExtension('security', ['firewalls' => ['main' => $firewall]]);
        }

        ExtensionLoader::prepend($container);

        $security = $this->getExtensionConfig($container, 'security');
        self::assertCount(\count($applicationValues) + 2, $security);
        $bundleFirewalls = end($security)['firewalls'] ?? null;
        self::assertIsArray($bundleFirewalls);
        $bundleFirewall = $bundleFirewalls['main'] ?? null;
        self::assertIsArray($bundleFirewall);
        self::assertSame($enabled, \array_key_exists('login_throttling', $bundleFirewall));
        if ($enabled) {
            self::assertSame([], $bundleFirewall['login_throttling']);
        }
    }

    public function testPrependWithAParameterAsFirewallConfiguration(): void
    {
        $container = $this->createContainer('prod');
        $container->registerExtension($this->createExtension('security'));
        $container->registerExtension((new CleverAgeUiProcessBundle())->getContainerExtension());
        $container->loadFromExtension('cleverage_ui_process', ['security' => ['configure_firewall' => '%env(bool:UI_FIREWALL)%']]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "cleverage_ui_process.security.configure_firewall" option must be a boolean, "string" given');

        ExtensionLoader::prepend($container);
    }

    public function testPrependWithoutTheConfiguredBundles(): void
    {
        $container = $this->createContainer('prod');

        ExtensionLoader::prepend($container);

        self::assertSame([], $this->getExtensionConfig($container, 'monolog'));
        self::assertSame([], $this->getExtensionConfig($container, 'doctrine_migrations'));
        self::assertSame([], $this->getExtensionConfig($container, 'security'));
        self::assertCount(1, $this->getExtensionConfig($container, 'framework'));
    }

    public function testPrependedFrameworkConfigurationComesFirst(): void
    {
        $container = $this->createContainer('prod');
        foreach (['monolog', 'doctrine_migrations', 'security', 'framework'] as $alias) {
            $container->registerExtension($this->createExtension($alias));
        }
        $container->loadFromExtension('framework', ['secret' => 'app']);

        ExtensionLoader::prepend($container);

        // The application configuration is processed last, so it can override the bundle one
        $framework = $this->getExtensionConfig($container, 'framework');
        self::assertCount(2, $framework);
        self::assertArrayHasKey('messenger', $framework[0]);
        self::assertSame(['secret' => 'app'], $framework[1]);
    }

    private function createContainer(string $env, ParameterBag $parameterBag = new ParameterBag()): ContainerBuilder
    {
        $parameterBag->add([
            'kernel.environment' => $env,
            'kernel.build_dir' => sys_get_temp_dir().'/build',
            'kernel.debug' => false,
            'kernel.project_dir' => sys_get_temp_dir(),
            'kernel.logs_dir' => sys_get_temp_dir().'/logs',
            'kernel.cache_dir' => sys_get_temp_dir().'/cache',
        ]);

        return new ContainerBuilder($parameterBag);
    }

    /**
     * The configurations of an extension: each one is an array here (any value is allowed since Symfony 8.2).
     *
     * @return list<array<mixed>>
     */
    private function getExtensionConfig(ContainerBuilder $container, string $name): array
    {
        $configs = [];
        foreach ($container->getExtensionConfig($name) as $config) {
            self::assertIsArray($config);
            $configs[] = $config;
        }

        return $configs;
    }

    private function createExtension(string $alias): Extension
    {
        return new class($alias) extends Extension {
            public function __construct(private readonly string $alias)
            {
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return $this->alias;
            }
        };
    }
}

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

use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Tests\App\ConstructorEntity\IntersectionConstructorLogRecord;
use CleverAge\UiProcessBundle\Tests\App\ConstructorEntity\OverridingTypeConstructorLogRecord;
use CleverAge\UiProcessBundle\Tests\App\ConstructorEntity\WideConstructorProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\LogRecord as TestLogRecord;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessSchedule as TestProcessSchedule;
use CleverAge\UiProcessBundle\Tests\App\Entity\User as TestUser;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\AbstractProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\ConstructorProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\NotExtending;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\TypeConstructorProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\VariadicConstructorProcessExecution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

#[CoversClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(EntityClasses::class)]
class ConfigurationTest extends TestCase
{
    /**
     * The default log levels are null: they depend on the kernel environment, resolved when the extension is loaded.
     */
    public function testDefaultConfiguration(): void
    {
        self::assertSame(
            [
                'security' => [
                    'roles' => ['ROLE_ADMIN'],
                    'permissions' => [],
                    'configure_firewall' => true,
                ],
                'logs' => [
                    'store_in_database' => true,
                    'database_level' => null,
                    'file_level' => null,
                    'report_increment_level' => 'Warning',
                    'database_max_days' => null,
                    'file_max_days' => null,
                ],
                'design' => [
                    'logo_path' => 'bundles/cleverageuiprocess/logo.jpg',
                ],
                'notification' => [
                    'enabled' => false,
                    'statuses' => ['failed', 'finish_with_report'],
                    'channels' => [],
                    'recipients' => [],
                ],
                'process_execution' => [
                    'heartbeat_interval' => 5,
                    'stale_after' => 900,
                    'entity_manager' => null,
                ],
                'entities' => [
                    'user' => ['class' => User::class],
                    'process_execution' => ['class' => ProcessExecution::class],
                    'log_record' => ['class' => LogRecord::class],
                    'process_schedule' => ['class' => ProcessSchedule::class],
                ],
            ],
            $this->process([])
        );
    }

    public function testRootName(): void
    {
        self::assertSame(
            'cleverage_ui_process',
            ExtensionLoader::getConfiguration()->getConfigTreeBuilder()->buildTree()->getName()
        );
    }

    public function testCustomConfiguration(): void
    {
        self::assertSame(
            [
                'security' => [
                    'roles' => ['ROLE_ADMIN', 'ROLE_OPERATOR'],
                    'permissions' => [
                        [
                            'processes' => ['import.*', 'export.products'],
                            'view' => ['ROLE_IMPORT'],
                            'execute' => ['ROLE_IMPORT_RUN', 'ROLE_OPERATOR'],
                            // Omitted: every user
                            'schedule' => ['ROLE_USER'],
                        ],
                        // An empty list: ROLE_ADMIN only
                        ['processes' => ['*'], 'execute' => [], 'schedule' => [], 'view' => ['ROLE_USER']],
                    ],
                    'configure_firewall' => false,
                ],
                'logs' => [
                    'store_in_database' => false,
                    'database_level' => 'Error',
                    'file_level' => 'Notice',
                    'report_increment_level' => 'Critical',
                    'database_max_days' => 30,
                    'file_max_days' => 180,
                ],
                'design' => [
                    'logo_path' => 'images/my-logo.png',
                ],
                'notification' => [
                    'enabled' => true,
                    'statuses' => ['failed', 'finish'],
                    'channels' => ['chat/slack', 'email'],
                    'recipients' => [
                        ['email' => 'ops@example.com', 'phone' => null],
                        ['phone' => '+33600000000', 'email' => null],
                    ],
                ],
                'process_execution' => [
                    'heartbeat_interval' => 10,
                    'stale_after' => 3600,
                    'entity_manager' => 'process_ui',
                ],
                'entities' => [
                    'user' => ['class' => TestUser::class],
                    'process_execution' => ['class' => TestProcessExecution::class],
                    'log_record' => ['class' => TestLogRecord::class],
                    'process_schedule' => ['class' => TestProcessSchedule::class],
                ],
            ],
            $this->process([
                'security' => [
                    'roles' => ['ROLE_ADMIN', 'ROLE_OPERATOR'],
                    'permissions' => [
                        ['processes' => ['import.*', 'export.products'], 'view' => ['ROLE_IMPORT'], 'execute' => ['ROLE_IMPORT_RUN', 'ROLE_OPERATOR']],
                        ['processes' => ['*'], 'execute' => [], 'schedule' => []],
                    ],
                    'configure_firewall' => false,
                ],
                'logs' => [
                    'store_in_database' => false,
                    'database_level' => 'Error',
                    'file_level' => 'Notice',
                    'report_increment_level' => 'Critical',
                    'database_max_days' => 30,
                    'file_max_days' => 180,
                ],
                'design' => ['logo_path' => 'images/my-logo.png'],
                'notification' => [
                    'enabled' => true,
                    'statuses' => ['failed', 'finish'],
                    'channels' => ['chat/slack', 'email'],
                    'recipients' => [['email' => 'ops@example.com'], ['phone' => '+33600000000']],
                ],
                'process_execution' => ['heartbeat_interval' => 10, 'stale_after' => 3600, 'entity_manager' => 'process_ui'],
                'entities' => [
                    // A leading backslash is removed
                    'user' => ['class' => '\\'.TestUser::class],
                    'process_execution' => ['class' => TestProcessExecution::class],
                    'log_record' => ['class' => TestLogRecord::class],
                    'process_schedule' => ['class' => TestProcessSchedule::class],
                ],
            ])
        );
    }

    /**
     * Constructors accepting the arguments of the class of the bundle with wider types (union, mixed, object,
     * intersection), or typed with the overriding entity of the application (its consistency with the configured class
     * of this entity is checked by the extension, see LoadExtensionTest).
     *
     * @return iterable<string, array{string, class-string}>
     */
    public static function provideValidEntityConstructors(): iterable
    {
        yield 'wider types' => ['process_execution', WideConstructorProcessExecution::class];
        yield 'object and intersection types' => ['log_record', IntersectionConstructorLogRecord::class];
        yield 'overriding entity type' => ['log_record', OverridingTypeConstructorLogRecord::class];
    }

    #[DataProvider('provideValidEntityConstructors')]
    public function testValidEntityConstructor(string $key, string $class): void
    {
        $config = $this->process(['entities' => [$key => ['class' => $class]]]);

        self::assertSame(['class' => $class], ((array) $config['entities'])[$key]);
    }

    public function testPartialConfigurationKeepsOtherDefaults(): void
    {
        $config = $this->process(['logs' => ['file_level' => 'Error']]);

        self::assertSame(
            [
                'file_level' => 'Error',
                'store_in_database' => true,
                'database_level' => null,
                'report_increment_level' => 'Warning',
                'database_max_days' => null,
                'file_max_days' => null,
            ],
            $config['logs']
        );
        self::assertSame(['roles' => ['ROLE_ADMIN'], 'permissions' => [], 'configure_firewall' => true], $config['security']);
    }

    public function testLastConfigurationWins(): void
    {
        $processor = new Processor();
        /** @var array<string, array<string, mixed>> $config */
        $config = $processor->processConfiguration(ExtensionLoader::getConfiguration(), [
            ['design' => ['logo_path' => 'first.png'], 'logs' => ['store_in_database' => false]],
            ['design' => ['logo_path' => 'second.png']],
        ]);

        self::assertSame('second.png', $config['design']['logo_path']);
        self::assertFalse($config['logs']['store_in_database']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidConfigurations(): iterable
    {
        yield 'unknown root key' => [['unknown' => true], 'Unrecognized option "unknown"'];
        yield 'unknown logs key' => [['logs' => ['level' => 'Debug']], 'Unrecognized option "level"'];
        yield 'store_in_database not a boolean' => [
            ['logs' => ['store_in_database' => 'yes']],
            'cleverage_ui_process.logs.store_in_database',
        ];
        yield 'database_max_days lower than 1' => [
            ['logs' => ['database_max_days' => 0]],
            'cleverage_ui_process.logs.database_max_days',
        ];
        yield 'file_max_days not an integer' => [
            ['logs' => ['file_max_days' => '30 days']],
            'cleverage_ui_process.logs.file_max_days',
        ];
        yield 'roles not an array' => [['security' => ['roles' => 'ROLE_ADMIN']], 'cleverage_ui_process.security.roles'];
        yield 'role not a scalar' => [['security' => ['roles' => [['ROLE_ADMIN']]]], 'cleverage_ui_process.security.roles'];
        yield 'permission without processes' => [['security' => ['permissions' => [['view' => ['ROLE_IMPORT']]]]], 'cleverage_ui_process.security.permissions.0'];
        yield 'permission with empty processes' => [['security' => ['permissions' => [['processes' => []]]]], 'cleverage_ui_process.security.permissions.0.processes'];
        yield 'permission with an empty pattern' => [['security' => ['permissions' => [['processes' => ['']]]]], 'cleverage_ui_process.security.permissions.0.processes'];
        yield 'permission with an empty role' => [['security' => ['permissions' => [['processes' => ['*'], 'execute' => ['']]]]], 'cleverage_ui_process.security.permissions.0.execute'];
        yield 'permission with an unknown attribute' => [['security' => ['permissions' => [['processes' => ['*'], 'delete' => ['ROLE_ADMIN']]]]], 'Unrecognized option "delete"'];
        yield 'configure_firewall not a boolean' => [['security' => ['configure_firewall' => 'no']], 'cleverage_ui_process.security.configure_firewall'];
        yield 'logo_path not a scalar' => [['design' => ['logo_path' => ['a.png']]], 'cleverage_ui_process.design.logo_path'];
        yield 'unknown notification status' => [
            ['notification' => ['statuses' => ['started']]],
            'cleverage_ui_process.notification.statuses',
        ];
        yield 'heartbeat_interval lower than 1' => [
            ['process_execution' => ['heartbeat_interval' => 0]],
            'cleverage_ui_process.process_execution.heartbeat_interval',
        ];
        yield 'stale_after not an integer' => [
            ['process_execution' => ['stale_after' => '15 minutes']],
            'cleverage_ui_process.process_execution.stale_after',
        ];
        yield 'empty entity_manager' => [
            ['process_execution' => ['entity_manager' => '']],
            'cleverage_ui_process.process_execution.entity_manager',
        ];
        yield 'empty entity class' => [
            ['entities' => ['user' => ['class' => '']]],
            'cleverage_ui_process.entities.user.class',
        ];
        yield 'entity class not found' => [
            ['entities' => ['user' => ['class' => 'App\\Entity\\Missing']]],
            'Invalid configuration for path "cleverage_ui_process.entities.user.class": The class "App\\Entity\\Missing" does not exist.',
        ];
        yield 'entity class not extending the bundle one' => [
            ['entities' => ['process_execution' => ['class' => NotExtending::class]]],
            \sprintf('The class "%s" must extend "%s".', NotExtending::class, ProcessExecution::class),
        ];
        yield 'entity class extending another entity of the bundle' => [
            ['entities' => ['user' => ['class' => TestProcessExecution::class]]],
            \sprintf('The class "%s" must extend "%s".', TestProcessExecution::class, User::class),
        ];
        yield 'abstract entity class' => [
            ['entities' => ['process_execution' => ['class' => AbstractProcessExecution::class]]],
            \sprintf('The class "%s" must be instantiable', AbstractProcessExecution::class),
        ];
        yield 'entity class requiring more constructor arguments' => [
            ['entities' => ['process_execution' => ['class' => ConstructorProcessExecution::class]]],
            \sprintf('The constructor of "%s" must not require more arguments than the one of "%s" (3)', ConstructorProcessExecution::class, ProcessExecution::class),
        ];
        yield 'entity class with incompatible constructor arguments' => [
            ['entities' => ['process_execution' => ['class' => TypeConstructorProcessExecution::class]]],
            \sprintf('The argument #1 ($context) of the constructor of "%s" must accept the type of the argument #1 ($code) of the constructor of "%s" (string)', TypeConstructorProcessExecution::class, ProcessExecution::class),
        ];
        yield 'entity class with a variadic constructor argument of another type' => [
            ['entities' => ['process_execution' => ['class' => VariadicConstructorProcessExecution::class]]],
            \sprintf('The argument #3 ($arguments) of the constructor of "%s" must accept the type of the argument #3 ($context) of the constructor of "%s" (?array)', VariadicConstructorProcessExecution::class, ProcessExecution::class),
        ];
        yield 'notification recipient without email nor phone' => [
            ['notification' => ['recipients' => [[]]]],
            'A notification recipient must have an "email" or a "phone".',
        ];
    }

    /**
     * @return iterable<string, array{string, int|string}>
     */
    public static function provideValidLevels(): iterable
    {
        yield 'name' => ['database_level', 'Error'];
        yield 'lower case name' => ['file_level', 'error'];
        yield 'upper case name' => ['database_level', 'ERROR'];
        yield 'value' => ['file_level', 400];
        yield 'numeric string' => ['database_level', '400'];
        yield 'report increment level, lower case name' => ['report_increment_level', 'error'];
    }

    /**
     * Levels kept as is (validated by the extension, see LoadExtensionTest).
     */
    #[DataProvider('provideValidLevels')]
    public function testValidLevel(string $option, int|string $level): void
    {
        $config = $this->process(['logs' => [$option => $level]]);

        self::assertIsArray($config['logs']);
        self::assertSame($level, $config['logs'][$option]);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('provideInvalidConfigurations')]
    public function testInvalidConfiguration(array $config, string $expectedMessage): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->process($config);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        /** @var array<string, mixed> $processedConfig */
        $processedConfig = (new Processor())->processConfiguration(ExtensionLoader::getConfiguration(), [$config]);

        return $processedConfig;
    }
}

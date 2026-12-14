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

namespace CleverAge\UiProcessBundle\Tests\Manager;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

#[CoversClass(ProcessConfigurationsManager::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
class ProcessConfigurationsManagerTest extends TestCase
{
    public function testPublicAndPrivateProcesses(): void
    {
        $manager = $this->createManager([
            'public.one' => $this->rawProcess(),
            'private.one' => $this->rawProcess(public: false),
            'public.two' => $this->rawProcess(),
        ]);

        $codes = static function (array $configurations): array {
            /** @var array<ProcessConfiguration> $processConfigurations */
            $processConfigurations = $configurations;

            return array_values(
                array_map(static fn (ProcessConfiguration $configuration): string => $configuration->getCode(), $processConfigurations)
            );
        };

        self::assertSame(['public.one', 'public.two'], $codes($manager->getPublicProcesses()));
        self::assertSame(['private.one'], $codes($manager->getPrivateProcesses()));
    }

    public function testUiOptionsOfAnUnknownProcess(): void
    {
        self::assertNull($this->createManager(['test.process' => $this->rawProcess()])->getUiOptions('unknown'));
    }

    public function testDefaultUiOptions(): void
    {
        $options = $this->createManager(['test.process' => $this->rawProcess()])->getUiOptions('test.process');

        self::assertEquals(['source' => null, 'target' => null, 'ui_launch_mode' => 'modal', 'run' => null, 'form' => []], $options);
    }

    /**
     * "form: ~" (or an empty "form:") is an empty form, as in 3.x.
     */
    public function testNullFormIsAnEmptyForm(): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess(['ui' => [
            'ui_launch_mode' => 'form',
            'form' => null,
        ]])]);

        self::assertSame([], $manager->getUiOptions('test.process')['form'] ?? null);
        self::assertEquals(
            $this->createManager(['test.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form']])])->getLaunchFormOptions('test.process'),
            $manager->getLaunchFormOptions('test.process')
        );
    }

    /**
     * The launch form is resolved by getLaunchFormOptions() only: an invalid "form" option does not break the other
     * pages (process list, executions).
     */
    public function testLaunchFormIsNotResolved(): void
    {
        $form = ['input' => ['type' => 'App\\Missing'], 'context' => ['a b' => 'text']];
        $manager = $this->createManager(['test.process' => $this->rawProcess(['ui' => [
            'source' => 'ERP',
            'form' => $form,
        ]])]);

        $options = $manager->getUiOptions('test.process');

        self::assertNotNull($options);
        self::assertSame('ERP', $options['source']);
        self::assertSame($form, $options['form']);
    }

    public function testPublicLaunchFormOptions(): void
    {
        $form = ['context' => ['foo' => ['default' => 'bar']]];
        $manager = $this->createManager([
            'test.form' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => $form]]),
            'test.private' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => $form]], false),
            'test.modal' => $this->rawProcess(['ui' => ['form' => $form]]),
        ]);

        self::assertSame(['foo' => 'bar'], $manager->getPublicLaunchFormOptions('test.form')['data']['context'] ?? null);
        // Nothing of a private process, nor of a process launched without form
        self::assertNull($manager->getPublicLaunchFormOptions('test.private'));
        self::assertNull($manager->getPublicLaunchFormOptions('test.modal'));
        self::assertNull($manager->getPublicLaunchFormOptions('test.unknown'));
    }

    public function testPublicLaunchFormOptionsWithARemovedUiOption(): void
    {
        $manager = $this->createManager(['test.form' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'entrypoint_type' => 'file']])]);

        $this->expectException(UndefinedOptionsException::class);

        $manager->getPublicLaunchFormOptions('test.form');
    }

    public function testConfiguredUiOptions(): void
    {
        $form = ['input' => ['default' => 'data.csv'], 'context' => ['foo' => ['default' => 'bar']]];
        $manager = $this->createManager([
            'test.process' => $this->rawProcess([
                'ui' => [
                    'source' => 'source',
                    'target' => 'target',
                    'ui_launch_mode' => 'form',
                    'run' => true,
                    'form' => $form,
                ],
            ]),
        ]);

        $options = $manager->getUiOptions('test.process');

        self::assertNotNull($options);
        self::assertSame('source', $options['source']);
        self::assertSame('target', $options['target']);
        self::assertSame('form', $options['ui_launch_mode']);
        /** @var mixed $run the PHPDoc type of the option is wrong */
        $run = $options['run'];
        self::assertTrue($run);
        self::assertSame($form, $options['form']);
    }

    /**
     * The UI options removed in 4.0 (deprecated since 3.5) fail with a message naming their replacement, rather than
     * the generic message of the OptionsResolver, wherever the UI options are resolved (process list, launch page,
     * cache warmer).
     *
     * @param array<string, mixed> $ui
     */
    #[DataProvider('provideRemovedUiOptions')]
    public function testRemovedUiOptions(array $ui, string $message): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess(['ui' => $ui])]);

        foreach ([
            static fn () => $manager->getUiOptions('test.process'),
            static fn () => $manager->getLaunchFormOptions('test.process'),
            static fn () => $manager->checkOptions('test.process'),
        ] as $call) {
            try {
                $call();
                self::fail('A removed UI option is expected to fail.');
            } catch (UndefinedOptionsException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        // The other options are still resolved
        self::assertSame(['database_max_days' => null, 'file_max_days' => null], $manager->getLogsOptions('test.process'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideRemovedUiOptions(): iterable
    {
        yield 'entrypoint_type' => [
            ['entrypoint_type' => 'file'],
            'The "entrypoint_type" UI option of the process "test.process" was removed in 4.0: use "form.input.type" instead (see UPGRADE.md).',
        ];
        yield 'default' => [
            ['ui_launch_mode' => 'form', 'default' => ['input' => 'data.csv']],
            'The "default" UI option of the process "test.process" was removed in 4.0: use "form.input.default" and "form.context.<key>.default" instead (see UPGRADE.md).',
        ];
        yield 'constraints' => [
            ['form' => ['input' => null], 'constraints' => []],
            'The "constraints" UI option of the process "test.process" was removed in 4.0: use "form.constraints" instead (see UPGRADE.md).',
        ];
    }

    public function testUnknownUiOption(): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess(['ui' => ['entrypoint' => 'file']])]);

        $this->expectException(UndefinedOptionsException::class);
        $this->expectExceptionMessage('The option "entrypoint" does not exist.');
        $manager->getUiOptions('test.process');
    }

    public function testInvalidLaunchMode(): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'popup']])]);

        $this->expectException(InvalidOptionsException::class);
        $manager->getUiOptions('test.process');
    }

    public function testNotificationOptionsOfAnUnknownProcess(): void
    {
        self::assertNull($this->createManager(['test.process' => $this->rawProcess()])->getNotificationOptions('unknown'));
    }

    public function testDefaultNotificationOptions(): void
    {
        self::assertSame(
            ['enabled' => null, 'statuses' => null, 'channels' => null, 'recipients' => null],
            $this->createManager(['test.process' => $this->rawProcess()])->getNotificationOptions('test.process')
        );
    }

    public function testConfiguredNotificationOptions(): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess([
            'ui' => ['source' => 'ERP'],
            'notification' => [
                'enabled' => true,
                'statuses' => ['finish'],
                'channels' => ['chat/slack'],
                'recipients' => [['email' => 'ops@example.com'], ['phone' => '+33600000000']],
            ],
        ])]);

        self::assertSame(
            [
                'enabled' => true,
                'statuses' => ['finish'],
                'channels' => ['chat/slack'],
                'recipients' => [['email' => 'ops@example.com', 'phone' => null], ['email' => null, 'phone' => '+33600000000']],
            ],
            $manager->getNotificationOptions('test.process')
        );
        // The "notification" option is accepted next to the "ui" one
        self::assertSame('ERP', $manager->getUiOptions('test.process')['source'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}>
     */
    public static function provideInvalidNotificationOptions(): iterable
    {
        yield 'not an array' => [['notification' => true], InvalidOptionsException::class];
        yield 'unknown key' => [['notification' => ['level' => 'Error']], UndefinedOptionsException::class];
        yield 'enabled not a boolean' => [['notification' => ['enabled' => 'yes']], InvalidOptionsException::class];
        yield 'unknown status' => [['notification' => ['statuses' => ['started']]], InvalidOptionsException::class];
        yield 'channels not an array' => [['notification' => ['channels' => 'email']], InvalidOptionsException::class];
        yield 'recipient without email nor phone' => [['notification' => ['recipients' => [[]]]], InvalidOptionsException::class];
        yield 'recipient unknown key' => [['notification' => ['recipients' => [['name' => 'Ops']]]], UndefinedOptionsException::class];
    }

    /**
     * @param array<string, mixed>     $options
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('provideInvalidNotificationOptions')]
    public function testInvalidNotificationOptions(array $options, string $exception): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess($options)]);

        $this->expectException($exception);
        $manager->getNotificationOptions('test.process');
    }

    public function testLogsOptionsOfAnUnknownProcess(): void
    {
        self::assertNull($this->createManager(['test.process' => $this->rawProcess()])->getLogsOptions('unknown'));
    }

    public function testDefaultLogsOptions(): void
    {
        self::assertSame(
            ['database_max_days' => null, 'file_max_days' => null],
            $this->createManager(['test.process' => $this->rawProcess()])->getLogsOptions('test.process')
        );
    }

    public function testConfiguredLogsOptions(): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess([
            'ui' => ['source' => 'ERP'],
            'notification' => ['enabled' => true],
            'logs' => ['database_max_days' => 30, 'file_max_days' => 365],
        ])]);

        self::assertSame(['database_max_days' => 30, 'file_max_days' => 365], $manager->getLogsOptions('test.process'));
        // The "logs" option is accepted next to the "ui" and "notification" ones
        self::assertSame('ERP', $manager->getUiOptions('test.process')['source'] ?? null);
        self::assertTrue($manager->getNotificationOptions('test.process')['enabled'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}>
     */
    public static function provideInvalidLogsOptions(): iterable
    {
        yield 'not an array' => [['logs' => 30], InvalidOptionsException::class];
        yield 'unknown key' => [['logs' => ['max_days' => 30]], UndefinedOptionsException::class];
        yield 'database_max_days not an integer' => [['logs' => ['database_max_days' => '30']], InvalidOptionsException::class];
        yield 'database_max_days lower than 1' => [['logs' => ['database_max_days' => 0]], InvalidOptionsException::class];
        yield 'file_max_days lower than 1' => [['logs' => ['file_max_days' => -1]], InvalidOptionsException::class];
    }

    /**
     * @param array<string, mixed>     $options
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('provideInvalidLogsOptions')]
    public function testInvalidLogsOptions(array $options, string $exception): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess($options)]);

        $this->expectException($exception);
        $manager->getLogsOptions('test.process');
    }

    /**
     * Each getter resolves its own option: an invalid option does not break the getters of the other options.
     */
    public function testInvalidOptionDoesNotBreakTheOtherOptions(): void
    {
        $manager = $this->createManager([
            'invalid.ui' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'unknown'], 'notification' => ['enabled' => true], 'logs' => ['database_max_days' => 30]]),
            'invalid.notification' => $this->rawProcess(['ui' => ['source' => 'Foo'], 'notification' => ['statuses' => ['unknown']], 'logs' => ['file_max_days' => 7]]),
            'invalid.logs' => $this->rawProcess(['ui' => ['source' => 'Foo'], 'notification' => ['enabled' => false], 'logs' => ['database_max_days' => 0]]),
            'unknown.option' => $this->rawProcess(['notifications' => ['enabled' => true], 'logs' => ['database_max_days' => 30]]),
        ]);

        self::assertSame(['enabled' => true, 'statuses' => null, 'channels' => null, 'recipients' => null], $manager->getNotificationOptions('invalid.ui'));
        self::assertSame(['database_max_days' => 30, 'file_max_days' => null], $manager->getLogsOptions('invalid.ui'));
        self::assertSame('Foo', $manager->getUiOptions('invalid.notification')['source'] ?? null);
        self::assertSame(['database_max_days' => null, 'file_max_days' => 7], $manager->getLogsOptions('invalid.notification'));
        self::assertSame('Foo', $manager->getUiOptions('invalid.logs')['source'] ?? null);
        self::assertSame(['enabled' => false, 'statuses' => null, 'channels' => null, 'recipients' => null], $manager->getNotificationOptions('invalid.logs'));
        // An unknown option is ignored by the getters
        self::assertSame(['database_max_days' => 30, 'file_max_days' => null], $manager->getLogsOptions('unknown.option'));
        self::assertSame('modal', $manager->getUiOptions('unknown.option')['ui_launch_mode'] ?? null);

        $this->expectException(InvalidOptionsException::class);
        $manager->getUiOptions('invalid.ui');
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testCheckValidOptions(): void
    {
        $manager = $this->createManager([
            'test.process' => $this->rawProcess(['ui' => ['source' => 'Foo', 'form' => ['unknown' => true]], 'notification' => ['enabled' => true], 'logs' => ['database_max_days' => 30]]),
            'no.options' => $this->rawProcess(),
            'other.options' => $this->rawProcess(['app' => ['unknown' => true], 'notifications' => 'typo']),
        ]);

        // The "form" UI option is not checked (see getLaunchFormOptions())
        $manager->checkOptions('test.process');
        // The options of the process are free, other bundles or the application may read their own
        $manager->checkOptions('other.options');
        $manager->checkOptions('no.options');
        $manager->checkOptions('unknown.process');
    }

    /**
     * @param array<string, mixed>                   $options
     * @param class-string<OptionsResolverException> $exception
     */
    #[DataProvider('provideInvalidOptionsToCheck')]
    public function testCheckInvalidOptions(array $options, string $exception, string $message): void
    {
        $manager = $this->createManager(['test.process' => $this->rawProcess($options)]);

        $this->expectException($exception);
        $this->expectExceptionMessage($message);
        $manager->checkOptions('test.process');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<OptionsResolverException>, string}>
     */
    public static function provideInvalidOptionsToCheck(): iterable
    {
        yield 'ui' => [['ui' => ['ui_launch_mode' => 'unknown']], InvalidOptionsException::class, 'ui_launch_mode'];
        yield 'notification' => [['notification' => ['statuses' => ['unknown']]], InvalidOptionsException::class, 'statuses'];
        yield 'logs' => [['logs' => ['database_max_days' => 0]], InvalidOptionsException::class, 'database_max_days'];
    }

    /**
     * @param array<string, array<string, mixed>> $rawConfiguration
     */
    private function createManager(array $rawConfiguration): ProcessConfigurationsManager
    {
        return new ProcessConfigurationsManager(new ProcessConfigurationRegistry($rawConfiguration, 'stop'));
    }

    /**
     * Raw configuration of a process with a single task, as the process bundle configuration would give it.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function rawProcess(array $options = [], bool $public = true): array
    {
        return [
            'options' => $options,
            'entry_point' => null,
            'end_point' => null,
            'description' => '',
            'help' => '',
            'public' => $public,
            'tasks' => [
                'data' => [
                    'service' => '@CleverAge\ProcessBundle\Task\DummyTask',
                    'options' => [],
                    'description' => '',
                    'help' => '',
                    'outputs' => [],
                    'errors' => [],
                    'error_outputs' => [],
                    'error_strategy' => null,
                    'log_level' => null,
                ],
            ],
        ];
    }
}

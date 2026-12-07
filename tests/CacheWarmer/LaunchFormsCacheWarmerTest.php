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

namespace CleverAge\UiProcessBundle\Tests\CacheWarmer;

use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Tests\App\Validator\Even;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

#[CoversClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(NotificationTrigger::class)]
class LaunchFormsCacheWarmerTest extends TestCase
{
    public function testIsOptional(): void
    {
        self::assertTrue($this->createWarmer([])->isOptional());
    }

    /**
     * @param array<string, mixed> $ui
     */
    #[DataProvider('provideValidUiOptions')]
    public function testValidLaunchForms(array $ui): void
    {
        $warmer = $this->createWarmer(['test.process' => $this->rawProcess($ui), 'private.process' => $this->rawProcess($ui, false)]);

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideValidUiOptions(): iterable
    {
        yield 'no UI options' => [[]];
        yield 'form' => [[
            'ui_launch_mode' => 'form',
            'form' => [
                'input' => ['type' => FileType::class, 'options' => ['label' => 'CSV file', 'constraints' => [['NotNull' => null]]]],
                'context' => [
                    'delimiter' => ['type' => ChoiceType::class, 'default' => ',', 'options' => ['choices' => [',' => ',', ';' => ';']]],
                    'count' => ['type' => IntegerType::class, 'default' => 2, 'options' => ['constraints' => [['Positive' => null], [Even::class => null]]]],
                    'from' => ['type' => DateType::class, 'default' => '2026-01-02', 'options' => ['widget' => 'single_text', 'input' => 'string']],
                ],
                'constraints' => [['Collection' => ['fields' => ['context' => [['Collection' => ['fields' => ['delimiter' => [['NotBlank' => null]]], 'allowExtraFields' => true]]]], 'allowExtraFields' => true]]],
            ],
        ]];
        yield 'form without the form launch mode' => [['form' => ['input' => ['default' => 'data.csv'], 'context' => ['delimiter' => null]]]];
        yield 'form launch mode without form' => [['ui_launch_mode' => 'form']];
    }

    /**
     * @param array<string, mixed>     $form
     * @param class-string<\Throwable> $previous
     */
    #[DataProvider('provideInvalidLaunchForms')]
    public function testInvalidLaunchForms(array $form, string $previous, string $message): void
    {
        $warmer = $this->createWarmer(['valid.process' => $this->rawProcess(), 'test.process' => $this->rawProcess(['form' => $form])]);

        try {
            $warmer->warmUp(sys_get_temp_dir());
            self::fail('An invalid launch form is expected to fail the warmup.');
        } catch (\LogicException $e) {
            self::assertStringStartsWith('The launch form ("form" UI option) of the process "test.process" is invalid: ', $e->getMessage());
            self::assertStringContainsString($message, $e->getMessage());
            self::assertInstanceOf($previous, $e->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>, string}>
     */
    public static function provideInvalidLaunchForms(): iterable
    {
        yield 'type that is not a form type' => [
            ['context' => ['comment' => ['type' => \stdClass::class]]],
            InvalidOptionsException::class,
            'must implement',
        ];
        yield 'file field in the context' => [
            ['context' => ['file' => ['type' => FileType::class]]],
            InvalidOptionsException::class,
            'file fields are only supported for the input',
        ];
        yield 'invalid context key' => [
            ['context' => ['a b' => null]],
            InvalidOptionsException::class,
            'is not a valid form field name',
        ];
    }

    /**
     * The UI options removed in 4.0 fail with a message naming their replacement, with or without launch form.
     *
     * @param array<string, mixed> $ui
     */
    #[DataProvider('provideRemovedUiOptions')]
    public function testRemovedUiOptions(array $ui, string $message): void
    {
        $warmer = $this->createWarmer(['valid.process' => $this->rawProcess(), 'test.process' => $this->rawProcess($ui)]);

        try {
            $warmer->warmUp(sys_get_temp_dir());
            self::fail('A removed UI option is expected to fail the warmup.');
        } catch (\LogicException $e) {
            self::assertSame('The options of the process "test.process" are invalid: '.$message, $e->getMessage());
            self::assertInstanceOf(UndefinedOptionsException::class, $e->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideRemovedUiOptions(): iterable
    {
        yield 'entrypoint_type' => [
            ['ui_launch_mode' => 'form', 'entrypoint_type' => 'file'],
            'The "entrypoint_type" UI option of the process "test.process" was removed in 4.0: use "form.input.type" instead (see UPGRADE.md).',
        ];
        yield 'default' => [
            ['ui_launch_mode' => 'form', 'form' => ['context' => ['delimiter' => null]], 'default' => ['context' => [['key' => 'delimiter', 'value' => ',']]]],
            'The "default" UI option of the process "test.process" was removed in 4.0: use "form.input.default" and "form.context.<key>.default" instead (see UPGRADE.md).',
        ];
        yield 'constraints without launch form' => [
            ['constraints' => [['NotNull' => null]]],
            'The "constraints" UI option of the process "test.process" was removed in 4.0: use "form.constraints" instead (see UPGRADE.md).',
        ];
    }

    /**
     * The "ui", "notification" and "logs" options of every process are checked, with or without launch form.
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideInvalidOptions')]
    public function testInvalidOptions(array $options, string $message): void
    {
        $process = $this->rawProcess();
        $process['options'] = $options;
        $warmer = $this->createWarmer(['valid.process' => $this->rawProcess(), 'test.process' => $process]);

        try {
            $warmer->warmUp(sys_get_temp_dir());
            self::fail('An invalid option is expected to fail the warmup.');
        } catch (\LogicException $e) {
            self::assertStringStartsWith('The options of the process "test.process" are invalid: ', $e->getMessage());
            self::assertStringContainsString($message, $e->getMessage());
            self::assertInstanceOf(OptionsResolverException::class, $e->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidOptions(): iterable
    {
        yield 'ui' => [['ui' => ['ui_launch_mode' => 'unknown']], 'ui_launch_mode'];
        yield 'notification' => [['notification' => ['statuses' => ['unknown']]], 'statuses'];
        yield 'logs' => [['logs' => ['database_max_days' => 0]], 'database_max_days'];
    }

    /**
     * The form is not built at warmup: the options of the form types, the default values and the constraint validators
     * depend on the runtime, they are checked when the launch form is displayed.
     */
    #[DoesNotPerformAssertions]
    public function testFormNotBuilt(): void
    {
        $this->createWarmer(['test.process' => $this->rawProcess(['form' => ['context' => [
            'comment' => ['type' => TextType::class, 'options' => ['choices' => ['a' => 'a']]],
            'from' => ['type' => DateType::class, 'default' => 'yesterday', 'options' => ['widget' => 'single_text']],
        ]]])])->warmUp(sys_get_temp_dir());
    }

    /**
     * @param array<string, array<string, mixed>> $configurations
     */
    private function createWarmer(array $configurations): LaunchFormsCacheWarmer
    {
        return new LaunchFormsCacheWarmer(new ProcessConfigurationsManager(new ProcessConfigurationRegistry($configurations, 'stop')));
    }

    /**
     * Raw configuration of a process with a single task, as the process bundle configuration would give it.
     *
     * @param array<string, mixed> $ui
     *
     * @return array<string, mixed>
     */
    private function rawProcess(array $ui = [], bool $public = true): array
    {
        return [
            'options' => [] === $ui ? [] : ['ui' => $ui],
            'entry_point' => 'data',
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

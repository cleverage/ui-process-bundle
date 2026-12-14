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

namespace CleverAge\UiProcessBundle\Tests\Form\Type;

use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistry;
use CleverAge\UiProcessBundle\Form\ContextValueException;
use CleverAge\UiProcessBundle\Form\ContextValueNormalizer;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\ContextFormType;
use CleverAge\UiProcessBundle\Form\Type\ProcessContextType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Tests\Form\Fixtures\IntBackedEnum;
use CleverAge\UiProcessBundle\Tests\Form\Fixtures\PureEnum;
use CleverAge\UiProcessBundle\Tests\Form\Fixtures\StringBackedEnum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateIntervalType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormExtensionInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(ContextFormType::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(ContextValueNormalizer::class)]
#[UsesClass(ContextValueException::class)]
class ContextFormTypeTest extends TypeTestCase
{
    protected function setUp(): void
    {
        $this->dispatcher = new EventDispatcher();

        parent::setUp();
    }

    /**
     * @return list<FormExtensionInterface>
     */
    protected function getExtensions(): array
    {
        $registry = new ProcessConfigurationRegistry([
            'form.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'context' => ['delimiter' => ['type' => ChoiceType::class, 'default' => ',', 'options' => ['choices' => ['Comma' => ',', 'Semicolon' => ';']]]],
                'allow_extra_context' => false,
            ]]]),
            'modal.process' => $this->rawProcess(),
            'free.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form']]),
            'date.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'context' => ['day' => ['type' => DateType::class, 'options' => ['widget' => 'single_text']]],
                'allow_extra_context' => false,
            ]]]),
            'broken.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'context' => ['code' => ['type' => 'App\\NotAFormType']],
            ]]]),
            // A UI option removed in 4.0, a misspelled option of the launch form
            'removed_option.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'entrypoint_type' => 'file']]),
            'misspelled.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'contxt' => ['code' => ['type' => TextType::class]],
            ]]]),
            'private.process' => ['public' => false] + $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'context' => ['secret' => ['default' => 'hidden']],
            ]]]),
            'typed.process' => $this->rawProcess(['ui' => ['ui_launch_mode' => 'form', 'form' => [
                'context' => [
                    'backed' => ['type' => EnumType::class, 'options' => ['class' => StringBackedEnum::class]],
                    'int_backed' => ['type' => EnumType::class, 'options' => ['class' => IntBackedEnum::class]],
                    'pure' => ['type' => EnumType::class, 'options' => ['class' => PureEnum::class]],
                    'multiple' => ['type' => EnumType::class, 'options' => ['class' => StringBackedEnum::class, 'multiple' => true]],
                    'immutable' => ['type' => DateType::class, 'options' => ['widget' => 'single_text', 'input' => 'datetime_immutable']],
                    'duration' => ['type' => DateIntervalType::class],
                ],
            ]]]),
        ], 'stop');

        return [
            new PreloadedExtension([new ContextFormType(new ProcessConfigurationsManager($registry))], []),
            new ValidatorExtension(Validation::createValidator()),
        ];
    }

    public function testDeclaredFieldsOfTheProcess(): void
    {
        $form = $this->factory->create(ContextFormType::class, null, ['process' => 'form.process']);

        self::assertSame(['delimiter'], array_keys($form->all()));
    }

    public function testFreePairsWithoutLaunchForm(): void
    {
        foreach ([null, 'unknown.process', 'modal.process', 'free.process'] as $process) {
            $form = $this->factory->create(ContextFormType::class, null, ['process' => $process]);

            self::assertSame(['extra'], array_keys($form->all()), (string) $process);
        }
    }

    public function testRows(): void
    {
        $form = $this->factory->create(ContextFormType::class, [['key' => 'delimiter', 'value' => ';']], ['process' => 'form.process', 'as_rows' => true]);
        self::assertSame(';', $form->get('delimiter')->getData());

        $form->submit(['delimiter' => ',']);

        self::assertTrue($form->isSynchronized());
        self::assertSame([['key' => 'delimiter', 'value' => ',']], $form->getData());
    }

    public function testStoredDateIsReadBackByItsField(): void
    {
        // The stored scalar of a date (ATOM string) is read back as a date by a DateType field with the "datetime" input
        $form = $this->factory->create(ContextFormType::class, [['key' => 'day', 'value' => '2026-11-27T00:00:00+00:00']], ['process' => 'date.process', 'as_rows' => true]);

        $day = $form->get('day')->getData();
        self::assertInstanceOf(\DateTime::class, $day);
        self::assertSame('2026-11-27', $day->format('Y-m-d'));
    }

    public function testStoredValueUnreadableByItsFieldIsDisplayedEmpty(): void
    {
        $form = $this->factory->create(ContextFormType::class, [['key' => 'day', 'value' => 'not a date']], ['process' => 'date.process', 'as_rows' => true]);

        self::assertNull($form->get('day')->getData());
    }

    public function testStoredValuesAreReadBackIntoTheModelFormatOfTheirFields(): void
    {
        $rows = [
            ['key' => 'backed', 'value' => ','],
            ['key' => 'int_backed', 'value' => 10],
            ['key' => 'pure', 'value' => 'Foo'],
            ['key' => 'multiple', 'value' => [',']],
            ['key' => 'immutable', 'value' => '2026-11-27T00:00:00+00:00'],
            ['key' => 'duration', 'value' => '-P0Y0M7DT0H0M0S'],
        ];
        $form = $this->factory->create(ContextFormType::class, $rows, ['process' => 'typed.process', 'as_rows' => true]);

        self::assertSame(StringBackedEnum::Comma, $form->get('backed')->getData());
        self::assertSame(IntBackedEnum::Ten, $form->get('int_backed')->getData());
        self::assertSame(PureEnum::Foo, $form->get('pure')->getData());
        self::assertSame([StringBackedEnum::Comma], $form->get('multiple')->getData());
        $immutable = $form->get('immutable')->getData();
        self::assertInstanceOf(\DateTimeImmutable::class, $immutable);
        self::assertSame('2026-11-27', $immutable->format('Y-m-d'));
        $duration = $form->get('duration')->getData();
        self::assertInstanceOf(\DateInterval::class, $duration);
        self::assertSame(7, $duration->d);
        self::assertSame(1, $duration->invert);
    }

    public function testStoredEnumValuesAreNotLostWhenSavedAgain(): void
    {
        $rows = [['key' => 'backed', 'value' => ','], ['key' => 'pure', 'value' => 'Foo']];
        $form = $this->factory->create(ContextFormType::class, $rows, ['process' => 'typed.process', 'as_rows' => true]);

        // The view values of the stored cases, submitted again as is
        $form->submit(['backed' => $form->get('backed')->getViewData(), 'pure' => $form->get('pure')->getViewData()]);

        self::assertTrue($form->isSynchronized());
        self::assertSame([['key' => 'backed', 'value' => ','], ['key' => 'pure', 'value' => 'Foo']], \array_slice((array) $form->getData(), 0, 2));
    }

    public function testUnknownStoredEnumValueIsDisplayedEmpty(): void
    {
        $form = $this->factory->create(ContextFormType::class, [['key' => 'backed', 'value' => 'unknown']], ['process' => 'typed.process', 'as_rows' => true]);

        self::assertNull($form->get('backed')->getData());
    }

    public function testReadStoredContextListsTheUndisplayedKeys(): void
    {
        $fields = ['day' => ['type' => DateType::class, 'options' => ['widget' => 'single_text'], 'default' => null]];
        $rows = [
            ['key' => 'execution_user', 'value' => 'admin@example.com'],
            ['key' => 'day', 'value' => 'not a date'],
            ['key' => 'legacy', 'value' => '1'],
        ];

        [$context, $undisplayed] = ContextFormType::readStoredContext($this->factory, $fields, $rows, false);

        self::assertSame(['legacy' => '1'], $context);
        self::assertSame(['execution_user', 'day', 'legacy'], $undisplayed);
        // With free key/value pairs, an undeclared key is displayed
        self::assertSame(['execution_user', 'day'], ContextFormType::readStoredContext($this->factory, $fields, $rows, true)[1]);
    }

    public function testStoredExecutionUserIsNotDisplayedAndRemovedOnSave(): void
    {
        $rows = [['key' => 'execution_user', 'value' => 'admin@example.com'], ['key' => 'a', 'value' => '1']];
        $form = $this->factory->create(ContextFormType::class, $rows, ['as_rows' => true]);

        self::assertSame([['key' => 'a', 'value' => '1']], array_values((array) $form->get('extra')->getData()));

        $form->submit(['extra' => [['key' => 'a', 'value' => '1']]]);

        self::assertSame([['key' => 'a', 'value' => '1']], $form->getData());
    }

    public function testExecutionUserIsReservedInASchedule(): void
    {
        $form = $this->factory->create(ContextFormType::class, null, ['as_rows' => true]);
        $form->submit(['extra' => [['key' => 'execution_user', 'value' => 'someone@example.com']]]);

        self::assertFalse($form->isValid());
        self::assertStringContainsString('is reserved: it is only set when a process is launched from the UI.', (string) $form->getErrors(true));
    }

    /**
     * An invalid UI option (e.g. removed in 4.0) or a misspelled option of the launch form does not break the form.
     */
    public function testInvalidUiOptionsFallBackToFreePairs(): void
    {
        self::assertSame(['extra'], array_keys($this->factory->create(ContextFormType::class, null, ['process' => 'removed_option.process'])->all()));
        self::assertSame(['extra'], array_keys($this->factory->create(ContextFormType::class, null, ['process' => 'misspelled.process'])->all()));
    }

    public function testPrivateProcessHasOnlyFreePairs(): void
    {
        $form = $this->factory->create(ContextFormType::class, null, ['process' => 'private.process']);

        self::assertSame(['extra'], array_keys($form->all()));
    }

    public function testInvalidLaunchFormFallsBackToFreePairs(): void
    {
        $form = $this->factory->create(ContextFormType::class, null, ['process' => 'broken.process']);

        self::assertSame(['extra'], array_keys($form->all()));
    }

    public function testRowsWithFreePairs(): void
    {
        $form = $this->factory->create(ContextFormType::class, [['key' => 'a', 'value' => '1'], ['key' => 'b', 'value' => '2'], ['key' => 'a', 'value' => '3']], ['as_rows' => true]);

        // The last row of a key wins
        self::assertSame([['key' => 'a', 'value' => '3'], ['key' => 'b', 'value' => '2']], array_values((array) $form->get('extra')->getData()));

        $form->submit(['extra' => [['key' => 'c', 'value' => '4']]]);

        self::assertSame([['key' => 'c', 'value' => '4']], $form->getData());
    }

    public function testKeyValueArrayByDefault(): void
    {
        $form = $this->factory->create(ContextFormType::class, null, ['process' => 'form.process']);
        $form->submit(['delimiter' => ';']);

        self::assertSame(['delimiter' => ';'], $form->getData());
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function rawProcess(array $options = []): array
    {
        return [
            'options' => $options,
            'entry_point' => null,
            'end_point' => null,
            'description' => '',
            'help' => '',
            'public' => true,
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

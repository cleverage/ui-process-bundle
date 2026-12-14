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

namespace CleverAge\UiProcessBundle\Form\Type;

use CleverAge\UiProcessBundle\Controller\Admin\Process\LaunchAction;
use CleverAge\UiProcessBundle\Form\ContextValueException;
use CleverAge\UiProcessBundle\Form\ContextValueNormalizer;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateIntervalType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The context of a process: the fields declared in the "form.context" UI option of the process (its launch form), and
 * the free key/value pairs ("extra") when the process allows them. Without process, or when the process declares no
 * launch form, only the free pairs are available.
 *
 * Its data is the context as a "key => value" array. With the "as_rows" option, it is read from and written to a list of
 * "{key, value}" rows, as stored by a ProcessSchedule: the values are then converted into scalars (enums, dates...),
 * so that they can be stored as JSON, and read back into the model format of their field. The "execution_user" key is
 * reserved: it is never displayed, so it is removed when the schedule is saved.
 *
 * @phpstan-import-type LaunchFormOptions from LaunchFormOptionsResolver
 * @phpstan-import-type LaunchFormField from LaunchFormOptionsResolver
 *
 * @internal
 *
 * @template-extends AbstractType<array<string, mixed>|list<array{key: int|string, value: mixed}>|null>
 */
final class ContextFormType extends AbstractType
{
    /**
     * The message of the reserved "execution_user" key in a schedule: there is no connected user.
     */
    public const string SCHEDULE_EXECUTION_USER_MESSAGE = 'The context key {{ value }} is reserved: it is only set when a process is launched from the UI.';

    public function __construct(private readonly ProcessConfigurationsManager $configurationsManager)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var string|null $process */
        $process = $options['process'];
        /** @var array{context: array<string, LaunchFormField>, allow_extra_context: bool}|null $form */
        $form = $options['launch_form'] ?? $this->getLaunchForm($process);
        $fields = $form['context'] ?? [];
        $allowExtra = $form['allow_extra_context'] ?? true;

        // Not "required: false": a child of a form that is not required is never required (HTML attribute), the
        // declared fields follow their own "required" option, not required by default (a required checkbox must be
        // checked); the free context pairs are not required
        foreach ($fields as $key => $field) {
            /** @var class-string<FormTypeInterface<mixed>> $type */
            $type = $field['type'];
            $builder->add($key, $type, $field['options'] + ['required' => false]);
        }
        if ($allowExtra) {
            $builder->add(
                'extra',
                CollectionType::class,
                [
                    'entry_type' => ProcessContextType::class,
                    'entry_options' => ['reserved_keys' => array_keys($fields), 'reserve_execution_user' => true]
                        + (true === $options['as_rows'] ? ['execution_user_message' => self::SCHEDULE_EXECUTION_USER_MESSAGE] : []),
                    'allow_add' => true,
                    'allow_delete' => true,
                    'required' => false,
                    'mapped' => false,
                    'label' => [] === $fields ? false : 'Context (key/value)',
                ]
            );
            // On POST_SET_DATA: the data mapper resets the unmapped children with their configured data after PRE_SET_DATA
            $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event) use ($fields): void {
                // The normalized data: the model data are rows with "as_rows"
                /** @var array<string, mixed> $data */
                $data = $event->getForm()->getNormData() ?? [];
                $rows = [];
                foreach (array_diff_key($data, $fields) as $key => $value) {
                    $rows[] = ['key' => $key, 'value' => $value];
                }
                $event->getForm()->get('extra')->setData($rows);
            });
        }
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use ($fields): void {
            /** @var array<string, mixed> $data */
            $data = $event->getData() ?? [];
            $extra = [];
            if ($event->getForm()->has('extra')) {
                /** @var array<mixed> $rows */
                $rows = $event->getForm()->get('extra')->getData() ?? [];
                // A row without key is left out (it is reported by the NotBlank constraint of ProcessContextType): a
                // null key is deprecated as array offset, and an empty key breaks the property paths of the process
                // constraints
                $extra = array_column(
                    array_filter($rows, static fn ($row): bool => \is_array($row) && null !== ($row['key'] ?? null) && '' !== $row['key']),
                    'value',
                    'key'
                );
            }
            // The declared keys take precedence, a free row with a declared key is reported by ProcessContextType
            $event->setData(array_intersect_key($data, $fields) + $extra);
        });

        if (true === $options['as_rows']) {
            $normalizer = new ContextValueNormalizer();
            $factory = $builder->getFormFactory();
            $builder->addModelTransformer(new CallbackTransformer(
                static fn (mixed $rows): array => self::readStoredContext($factory, $fields, $rows)[0],
                static function (mixed $context) use ($normalizer): array {
                    $rows = [];
                    foreach (\is_array($context) ? $context : [] as $key => $value) {
                        try {
                            $rows[] = ['key' => (string) $key, 'value' => $normalizer->normalize($value, (string) $key)];
                        } catch (ContextValueException $e) {
                            throw new TransformationFailedException($e->getMessage(), 0, $e, $e->messageTemplate, $e->parameters);
                        }
                    }

                    return $rows;
                }
            ));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // The code of the process whose launch form declares the fields of the context
        $resolver->setDefault('process', null);
        $resolver->setAllowedTypes('process', ['null', 'string']);
        // @internal The launch form of the process, as resolved by ProcessConfigurationsManager::getLaunchFormOptions():
        // resolved from the process code when null
        $resolver->setDefault('launch_form', null);
        $resolver->setAllowedTypes('launch_form', ['null', 'array']);
        // The data are a list of "{key, value}" rows (the context of a ProcessSchedule), not a "key => value" array
        $resolver->setDefault('as_rows', false);
        $resolver->setAllowedTypes('as_rows', 'bool');
    }

    #[\Override]
    public function getParent(): string
    {
        return FormType::class;
    }

    /**
     * The stored context of a schedule, as displayed by the form, and the stored keys which are not displayed, so removed
     * when the schedule is saved: the reserved "execution_user" key, the values that their field cannot read (e.g. a
     * value of a custom form type), and the keys that the launch form does not accept (not declared, without free
     * key/value pairs).
     *
     * @param array<string, LaunchFormField> $fields            the declared fields of the launch form
     * @param bool|null                      $allowExtraContext whether the free key/value pairs are displayed, null to
     *                                                          keep the undeclared keys in the context
     *
     * @return array{0: array<string, mixed>, 1: list<string>} the context, by key, and the keys which are not displayed
     */
    public static function readStoredContext(FormFactoryInterface $factory, array $fields, mixed $rows, ?bool $allowExtraContext = null): array
    {
        $context = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            // The last row of a key wins, as when the schedule is run
            if (\is_array($row) && \array_key_exists('key', $row)) {
                $context[\is_scalar($row['key']) ? (string) $row['key'] : ''] = $row['value'] ?? null;
            }
        }
        $undisplayed = [];
        if (\array_key_exists(LaunchAction::EXECUTION_USER, $context)) {
            unset($context[LaunchAction::EXECUTION_USER]);
            $undisplayed[] = LaunchAction::EXECUTION_USER;
        }
        foreach ($fields as $key => $field) {
            if (null === ($context[$key] ?? null)) {
                continue;
            }
            // The stored scalar back into the model format of the field (enum case, date, duration)
            $value = self::denormalize($field, $context[$key]);
            if (self::isReadableByField($factory, (string) $key, $field, $value)) {
                $context[$key] = $value;
            } else {
                // Displayed empty, instead of failing the whole page
                unset($context[$key]);
                $undisplayed[] = (string) $key;
            }
        }
        if (false === $allowExtraContext) {
            foreach (array_keys(array_diff_key($context, $fields)) as $key) {
                $undisplayed[] = (string) $key;
            }
        }

        return [$context, $undisplayed];
    }

    /**
     * @return LaunchFormOptions|null null without declared launch form: only the free key/value pairs are available
     */
    private function getLaunchForm(?string $process): ?array
    {
        if (null === $process || '' === $process) {
            return null;
        }

        try {
            // Null for a process that is not public (unknown, private): scheduled processes are validated by
            // IsValidProcessCode
            return $this->configurationsManager->getPublicLaunchFormOptions($process);
        } catch (OptionsResolverException) {
            // Invalid UI options or launch form (e.g. a misspelled option): they only break the launch page of the
            // process (see ProcessConfigurationsManager), the free key/value pairs are available
            return null;
        }
    }

    /**
     * Converts a value stored by ContextValueNormalizer back into the model format of its field: a case of the enum of an
     * "EnumType" field (by value for a backed enum, by name otherwise), a date of a date type and a duration of a
     * "DateIntervalType" field with their default input. Other values are returned as is.
     *
     * @param LaunchFormField $field
     */
    private static function denormalize(array $field, mixed $value): mixed
    {
        $type = $field['type'];
        $options = $field['options'];
        if (is_a($type, EnumType::class, true)) {
            $class = $options['class'] ?? null;
            if (!\is_string($class) || !enum_exists($class)) {
                return $value;
            }
            if (true === ($options['multiple'] ?? false)) {
                if (!\is_array($value)) {
                    return $value;
                }
                $cases = array_map(static fn (mixed $item): ?\UnitEnum => self::toEnumCase($class, $item), $value);

                return \in_array(null, $cases, true) ? $value : $cases;
            }

            return self::toEnumCase($class, $value) ?? $value;
        }
        if (!\is_string($value)) {
            return $value;
        }
        $input = $options['input'] ?? null;
        try {
            if (is_a($type, DateType::class, true) || is_a($type, DateTimeType::class, true) || is_a($type, TimeType::class, true)) {
                return match ($input ?? 'datetime') {
                    'datetime' => new \DateTime($value),
                    'datetime_immutable' => new \DateTimeImmutable($value),
                    default => $value,
                };
            }
            if (is_a($type, DateIntervalType::class, true) && 'dateinterval' === ($input ?? 'dateinterval')) {
                // An ISO 8601 duration, "-" prefixed when inverted
                $interval = new \DateInterval(ltrim($value, '-'));
                $interval->invert = str_starts_with($value, '-') ? 1 : 0;

                return $interval;
            }
        } catch (\Exception) {
            // Not a date or a duration: not readable by the field
        }

        return $value;
    }

    /**
     * @param class-string<\UnitEnum> $class
     */
    private static function toEnumCase(string $class, mixed $value): ?\UnitEnum
    {
        if (!\is_int($value) && !\is_string($value)) {
            return null;
        }
        foreach ($class::cases() as $case) {
            // Compared as strings: an integer backed value may have been entered as a string in a free pair
            if ($case instanceof \BackedEnum ? (string) $case->value === (string) $value : $case->name === $value) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @param LaunchFormField $field
     */
    private static function isReadableByField(FormFactoryInterface $factory, string $key, array $field, mixed $value): bool
    {
        $type = $field['type'];
        try {
            $form = $factory->createNamed($key, $type, null, $field['options'] + ['required' => false])->setData($value);
        } catch (TransformationFailedException|\LogicException|\TypeError|OptionsResolverException) {
            // Form::setData() rethrows the TransformationFailedException of the transformers as a LogicException; a
            // transformer typed for another value (e.g. the "choice_value" of an EnumType) throws a TypeError; an
            // option that the form type does not accept is not checked when the launch form is resolved
            return false;
        }

        // A value that the field displays empty (e.g. a value that is no longer a choice of a ChoiceType) would be
        // lost when the schedule is saved: not readable either
        $view = $form->getViewData();

        return \in_array($value, [false, '', []], true) || !\in_array($view, [null, '', []], true);
    }
}

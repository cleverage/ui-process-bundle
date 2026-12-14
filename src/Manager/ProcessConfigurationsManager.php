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

namespace CleverAge\UiProcessBundle\Manager;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistryInterface;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @phpstan-import-type LaunchFormOptions from LaunchFormOptionsResolver
 *
 * @phpstan-type UiOptions array{
 *      'source': ?string,
 *      'target': ?string,
 *      'ui_launch_mode': ?string,
 *      'run': ?bool,
 *      'form': mixed
 *  }
 * @phpstan-type NotificationOptions array{
 *      'enabled': ?bool,
 *      'statuses': ?string[],
 *      'channels': ?list<string>,
 *      'recipients': ?array<array{'email': ?string, 'phone': ?string}>
 *  }
 * @phpstan-type LogsOptions array{
 *      'database_max_days': ?int,
 *      'file_max_days': ?int
 *  }
 */
final readonly class ProcessConfigurationsManager
{
    /**
     * The UI options removed in 4.0 (deprecated since 3.5), with their replacement.
     */
    private const array REMOVED_UI_OPTIONS = [
        'entrypoint_type' => '"form.input.type"',
        'default' => '"form.input.default" and "form.context.<key>.default"',
        'constraints' => '"form.constraints"',
    ];

    public function __construct(
        private ProcessConfigurationRegistryInterface $registry,
        private LaunchFormOptionsResolver $launchFormOptionsResolver = new LaunchFormOptionsResolver(),
    ) {
    }

    /** @return ProcessConfiguration[] */
    public function getPublicProcesses(): array
    {
        return array_filter($this->getConfigurations(), static fn (ProcessConfiguration $cfg) => $cfg->isPublic());
    }

    /** @return ProcessConfiguration[] */
    public function getPrivateProcesses(): array
    {
        return array_filter($this->getConfigurations(), static fn (ProcessConfiguration $cfg) => !$cfg->isPublic());
    }

    /**
     * The "form" option is not resolved (see getLaunchFormOptions()): an invalid launch form only breaks the launch
     * page of the process.
     *
     * @return UiOptions|null
     */
    public function getUiOptions(string $processCode): ?array
    {
        if (false === $this->registry->hasProcessConfiguration($processCode)) {
            return null;
        }

        $configuration = $this->registry->getProcessConfiguration($processCode);

        /** @var UiOptions $options */
        $options = $this->resolveOption($configuration->getOptions(), 'ui', $processCode);

        return $options;
    }

    /**
     * The launch form of the process: the "form" UI option, and the initial data of the form.
     *
     * @internal
     *
     * @return LaunchFormOptions|null
     */
    public function getLaunchFormOptions(string $processCode): ?array
    {
        $uiOptions = $this->getUiOptions($processCode);
        if (null === $uiOptions) {
            return null;
        }

        return $this->launchFormOptionsResolver->resolve($uiOptions['form'], $processCode);
    }

    /**
     * The launch form of a public process launched with a form ("ui_launch_mode: form"), for the forms which reuse it
     * (the context of a schedule): null for an unknown or private process, or a process without launch form, so that
     * nothing of a private process is disclosed.
     *
     * @internal
     *
     * @return LaunchFormOptions|null
     *
     * @throws OptionsResolverException when the UI options or the launch form of the process are invalid
     */
    public function getPublicLaunchFormOptions(string $processCode): ?array
    {
        if (!\array_key_exists($processCode, $this->getPublicProcesses())) {
            return null;
        }
        if ('form' !== ($this->getUiOptions($processCode)['ui_launch_mode'] ?? null)) {
            return null;
        }

        return $this->getLaunchFormOptions($processCode);
    }

    /**
     * The "notification" option of the process, null values are inherited from the bundle configuration.
     *
     * @return NotificationOptions|null
     */
    public function getNotificationOptions(string $processCode): ?array
    {
        if (false === $this->registry->hasProcessConfiguration($processCode)) {
            return null;
        }

        $configuration = $this->registry->getProcessConfiguration($processCode);

        /** @var NotificationOptions $options */
        $options = $this->resolveOption($configuration->getOptions(), 'notification', $processCode);

        return $options;
    }

    /**
     * The "logs" option of the process, null values are inherited from the bundle configuration.
     *
     * @return LogsOptions|null
     */
    public function getLogsOptions(string $processCode): ?array
    {
        if (false === $this->registry->hasProcessConfiguration($processCode)) {
            return null;
        }

        $configuration = $this->registry->getProcessConfiguration($processCode);

        /** @var LogsOptions $options */
        $options = $this->resolveOption($configuration->getOptions(), 'logs', $processCode);

        return $options;
    }

    /**
     * Checks the options of the process as a whole: the "ui" (except "form", see getLaunchFormOptions()),
     * "notification" and "logs" options. The other keys are ignored: the options of a process are free, other bundles or
     * the application may read their own. The getters resolve their own option only, so that an invalid option does not
     * break the others: this check reports any invalid option before it is used.
     *
     * @internal
     *
     * @throws OptionsResolverException
     */
    public function checkOptions(string $processCode): void
    {
        if (false === $this->registry->hasProcessConfiguration($processCode)) {
            return;
        }

        $names = ['ui', 'notification', 'logs'];
        $options = array_intersect_key($this->registry->getProcessConfiguration($processCode)->getOptions(), array_flip($names));
        $this->createResolver($names, $processCode)->resolve($options);
    }

    /**
     * Resolves one option of the process only, the other ones are ignored.
     *
     * @param array<int|string, mixed>   $options
     * @param 'ui'|'notification'|'logs' $name
     *
     * @return array<string, mixed>
     */
    private function resolveOption(array $options, string $name, string $processCode): array
    {
        /** @var array<string, array<string, mixed>> $resolved */
        $resolved = $this->createResolver([$name], $processCode)->resolve(array_intersect_key($options, [$name => true]));

        return $resolved[$name];
    }

    /**
     * @param list<'ui'|'notification'|'logs'> $names
     */
    private function createResolver(array $names, string $processCode): OptionsResolver
    {
        $resolver = new OptionsResolver();
        if (\in_array('notification', $names, true)) {
            $this->configureNotification($resolver);
        }
        if (\in_array('logs', $names, true)) {
            $this->configureLogs($resolver);
        }
        if (\in_array('ui', $names, true)) {
            $this->configureUi($resolver, $processCode);
        }

        return $resolver;
    }

    private function configureNotification(OptionsResolver $resolver): void
    {
        $resolver->setDefault('notification', []);
        $resolver->setAllowedTypes('notification', 'array');
        $resolver->setNormalizer('notification', static function (Options $options, array $notification): array {
            $notificationResolver = new OptionsResolver();
            $notificationResolver->setDefaults(['enabled' => null, 'statuses' => null, 'channels' => null, 'recipients' => null]);
            $notificationResolver->setAllowedTypes('enabled', ['null', 'bool']);
            $notificationResolver->setAllowedTypes('statuses', ['null', 'string[]']);
            $notificationResolver->setAllowedValues('statuses', static function (?array $statuses): bool {
                /** @var string[]|null $statusValues */
                $statusValues = $statuses;

                return null === $statusValues || [] === array_diff($statusValues, NotificationTrigger::values());
            });
            $notificationResolver->setAllowedTypes('channels', ['null', 'string[]']);
            $notificationResolver->setAllowedTypes('recipients', ['null', 'array[]']);
            $notificationResolver->setNormalizer('recipients', static function (Options $options, ?array $recipients): ?array {
                if (null === $recipients) {
                    return null;
                }
                $recipientResolver = new OptionsResolver();
                $recipientResolver->setDefaults(['email' => null, 'phone' => null]);
                $recipientResolver->setAllowedTypes('email', ['null', 'string']);
                $recipientResolver->setAllowedTypes('phone', ['null', 'string']);

                $recipientResolver->setNormalizer('phone', static function (Options $options, ?string $phone): ?string {
                    if (null === $options['email'] && null === $phone) {
                        throw new InvalidOptionsException('A notification recipient must have an "email" or a "phone".');
                    }

                    return $phone;
                });

                /** @var array<array<string, mixed>> $recipientRows */
                $recipientRows = $recipients;

                return array_values(array_map($recipientResolver->resolve(...), $recipientRows));
            });

            return $notificationResolver->resolve($notification);
        });
    }

    private function configureLogs(OptionsResolver $resolver): void
    {
        $resolver->setDefault('logs', []);
        $resolver->setAllowedTypes('logs', 'array');
        $resolver->setNormalizer('logs', static function (Options $options, array $logs): array {
            $logsResolver = new OptionsResolver();
            $logsResolver->setDefaults(['database_max_days' => null, 'file_max_days' => null]);
            foreach (['database_max_days', 'file_max_days'] as $option) {
                $logsResolver->setAllowedTypes($option, ['null', 'int']);
                $logsResolver->setAllowedValues($option, static fn (?int $days): bool => null === $days || $days >= 1);
            }

            return $logsResolver->resolve($logs);
        });
    }

    private function configureUi(OptionsResolver $resolver, string $processCode): void
    {
        $resolver->setDefault('ui', []);
        $resolver->setAllowedTypes('ui', 'array');
        $resolver->setNormalizer('ui', static function (Options $options, array $ui) use ($processCode): array {
            // A dedicated message rather than the generic one of the OptionsResolver, listing the defined options
            foreach (self::REMOVED_UI_OPTIONS as $option => $replacement) {
                if (\array_key_exists($option, $ui)) {
                    throw new UndefinedOptionsException(\sprintf('The "%s" UI option of the process "%s" was removed in 4.0: use %s instead (see UPGRADE.md).', $option, $processCode, $replacement));
                }
            }

            $uiResolver = new OptionsResolver();
            $uiResolver->setDefaults(
                [
                    'source' => null,
                    'target' => null,
                    'ui_launch_mode' => 'modal',
                    'run' => null,
                    // Resolved by getLaunchFormOptions()
                    'form' => [],
                ]
            );
            $uiResolver->setAllowedValues('ui_launch_mode', ['modal', null, 'form']);
            // "form: ~" (or an empty "form:") is an empty form, as in 3.x
            $uiResolver->setNormalizer('form', static fn (Options $options, mixed $form): mixed => $form ?? []);

            return $uiResolver->resolve($ui);
        });
    }

    /** @return ProcessConfiguration[] */
    private function getConfigurations(): array
    {
        return $this->registry->getProcessConfigurations();
    }
}

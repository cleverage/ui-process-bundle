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

namespace CleverAge\UiProcessBundle;

use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Entity\UserInterface;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use Monolog\Level;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Notifier\NotifierInterface;

final class CleverAgeUiProcessBundle extends AbstractBundle
{
    /**
     * The root of the configuration (not the one guessed from the bundle name, clever_age_ui_process, renamed in
     * v4.0), set before the extension is built: it is read by prependExtension().
     */
    protected string $extensionAlias = 'cleverage_ui_process';

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new LoginThrottlingPass());
        $container->addCompilerPass(new CsrfProtectionPass());
        $container->addCompilerPass(new UploadedFileSubscriberPass());
        $container->addCompilerPass(new MonologFilterLevelPass());
        // Before the registration of the Doctrine event listeners (priority 0)
        $container->addCompilerPass(new EntitiesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }

    /**
     * The configured classes of the entities, for the static getEntityFqcn() of the EasyAdmin CRUD controllers.
     */
    #[\Override]
    public function boot(): void
    {
        $entityClasses = $this->container?->get('cleverage_ui_process.entity_classes');
        if ($entityClasses instanceof EntityClasses) {
            $entityClasses->register();
        }
    }

    /**
     * Never null: the extension built by AbstractBundle from configure(), prependExtension() and loadExtension().
     */
    #[\Override]
    public function getContainerExtension(): ExtensionInterface
    {
        $extension = parent::getContainerExtension();
        \assert($extension instanceof ExtensionInterface);

        return $extension;
    }

    /**
     * The root directory of the bundle (AbstractBundle guesses it from the class file).
     */
    #[\Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * Configuration tree of the bundle.
     *
     * @see https://symfony.com/doc/current/bundles/configuration.html
     */
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $rootNode = $definition->rootNode();

        $this->addSecuritySection($rootNode);
        $this->addLogSection($rootNode);
        $this->addDesignSection($rootNode);
        $this->addNotificationSection($rootNode);
        $this->addProcessExecutionSection($rootNode);
        $this->addEntitiesSection($rootNode);
    }

    /**
     * Configure the other bundles: Monolog handlers, migrations path, Messenger transport and security.
     *
     * The Messenger configuration is prepended (the application configuration wins). The other ones are appended, so
     * they override the application configuration: in particular the security one replaces the provider, login form and
     * logout of the application "main" firewall, unless the "security.configure_firewall" option is false.
     */
    #[\Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Written to the builder: the extension() method of the configurator given here prepends the configuration
        if ($builder->hasExtension('monolog')) {
            $this->configureMonolog($builder);
        }
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->loadFromExtension(
                'doctrine_migrations',
                [
                    'migrations_paths' => ['CleverAge\UiProcessBundle\Migrations' => __DIR__.'/Migrations'],
                ]
            );
        }
        $builder->prependExtensionConfig(
            'framework',
            [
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
        if ($builder->hasExtension('security') && $this->isFirewallConfigured($builder)) {
            $this->configureSecurity($builder);
        }
    }

    /**
     * Services, and their arguments given by the configuration.
     *
     * @param array<string, mixed> $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import(__DIR__.'/../config/services/*.php');

        /** @var array{
         *     security: array{roles: list<string>, permissions: list<array{processes: list<string>, view: list<string>, execute: list<string>, schedule: list<string>}>, configure_firewall: bool},
         *     logs: array{store_in_database: bool, database_level: string|int|null, file_level: string|int|null, report_increment_level: string, database_max_days: ?int, file_max_days: ?int},
         *     design: array{logo_path: string},
         *     notification: array{enabled: bool, ...},
         *     process_execution: array{heartbeat_interval: int, stale_after: int, entity_manager: ?string},
         *     entities: array<string, array{class: class-string}>,
         * } $config
         */
        // The default log levels depend on the kernel environment, unknown to the configuration tree
        $defaultLevel = 'dev' === $container->env() ? Level::Debug->name : Level::Info->name;
        $config['logs']['database_level'] ??= $defaultLevel;
        $config['logs']['file_level'] ??= $defaultLevel;
        $this->validateLogLevels($config['logs'], $builder);
        $this->configureEntities($builder, $config['entities']);

        $builder->getDefinition(UserCrudController::class)
            ->setArgument('$roles', array_combine($config['security']['roles'], $config['security']['roles']));
        $builder->getDefinition('cleverage_ui_process.security.process_voter')
            ->setArgument('$permissions', $config['security']['permissions']);

        $builder->getDefinition('cleverage_ui_process.monolog_handler.process')
            ->setArgument('$level', $config['logs']['file_level'])
            ->addMethodCall('setReportIncrementLevel', [$config['logs']['report_increment_level']])
        ;
        $builder->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')
            ->setArgument('$level', $config['logs']['database_level'])
            ->addMethodCall('setReportIncrementLevel', [$config['logs']['report_increment_level']])
            ->addMethodCall('setWriteRightAwayInterval', [$config['process_execution']['heartbeat_interval']]);
        if (!$config['logs']['store_in_database']) {
            $builder->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')
                ->addMethodCall('disable');
        }
        $builder->getDefinition('cleverage_ui_process.command.purge_logs')
            ->setArgument('$databaseMaxDays', $config['logs']['database_max_days'])
            ->setArgument('$fileMaxDays', $config['logs']['file_max_days']);

        $builder->getDefinition(ProcessDashboardController::class)
            ->setArgument('$logoPath', $config['design']['logo_path']);

        $builder->getDefinition('cleverage_ui_process.stop_checker.process_execution')
            ->replaceArgument(2, $config['process_execution']['heartbeat_interval']);
        $builder->getDefinition(ProcessExecutionCrudController::class)
            ->setArgument('$staleAfter', $config['process_execution']['stale_after']);
        if (null !== $config['process_execution']['entity_manager']) {
            $this->configureEntityManager($builder, $config['process_execution']['entity_manager']);
        }

        if (interface_exists(NotifierInterface::class)) {
            $builder->getDefinition('cleverage_ui_process.notifier.process_execution')
                ->setArgument('$defaultOptions', $config['notification']);
        } else {
            if ($config['notification']['enabled']) {
                throw new LogicException('The notification of the process executions requires symfony/notifier: run "composer require symfony/notifier".');
            }
            $builder->removeDefinition('cleverage_ui_process.notifier.process_execution');
        }
    }

    private function addSecuritySection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('security')->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('roles')
                            ->info('Roles that can be assigned to a user in the user edit form (ROLE_USER is always granted).')
                            ->defaultValue(['ROLE_ADMIN'])->scalarPrototype()->end()
                        ->end()
                        ->arrayNode('permissions')
                            ->info('Permissions on the processes (see ProcessVoter): the first rule whose "processes" patterns ("*" matches any characters) match the process code gives the roles granted to view its executions and logs, to execute it and to schedule it; an attribute omitted in a rule is granted to ROLE_USER, an empty list to ROLE_ADMIN only. Without a matching rule, every user (ROLE_USER) is granted everything; ROLE_ADMIN is always granted everything.')
                            ->example([['processes' => ['import.*'], 'view' => ['ROLE_IMPORT'], 'execute' => ['ROLE_IMPORT_RUN'], 'schedule' => ['ROLE_IMPORT_RUN']]])
                            ->arrayPrototype()
                                ->children()
                                    ->arrayNode('processes')
                                        ->info('Process codes or patterns.')
                                        ->isRequired()->requiresAtLeastOneElement()
                                        ->scalarPrototype()->cannotBeEmpty()->end()
                                    ->end()
                                    ->arrayNode('view')
                                        ->info('Roles granted to see the process in the list, its executions and its logs.')
                                        ->defaultValue(['ROLE_USER'])->scalarPrototype()->cannotBeEmpty()->end()
                                    ->end()
                                    ->arrayNode('execute')
                                        ->info('Roles granted to launch the process (UI, HTTP API), stop or mark as failed its executions.')
                                        ->defaultValue(['ROLE_USER'])->scalarPrototype()->cannotBeEmpty()->end()
                                    ->end()
                                    ->arrayNode('schedule')
                                        ->info('Roles granted to create, edit or delete the schedules of the process.')
                                        ->defaultValue(['ROLE_USER'])->scalarPrototype()->cannotBeEmpty()->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->booleanNode('configure_firewall')
                            ->info('Add the "process_user_provider" user provider and configure the "main" firewall of the application (overriding its provider, login form and logout); false: configure the security of the UI in the application. Must be a literal boolean.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addLogSection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('logs')->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('store_in_database')
                            ->info('Store the process logs in database (log_record table). The log file is always written.')
                            ->defaultValue(true)
                        ->end()
                        ->scalarNode('database_level')
                            ->info('Minimum Monolog level (name or value) of the log records stored in database (null: Debug in "dev" environment, else Info).')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('file_level')
                            ->info('Minimum Monolog level (name or value) of the log records written in the execution log file (null: Debug in "dev" environment, else Info).')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('report_increment_level')
                            ->info('Minimum Monolog level (name) from which a log record increments the execution report.')
                            ->defaultValue(Level::Warning->name)
                        ->end()
                        ->integerNode('database_max_days')
                            ->info('Days after which the log records are deleted from database by the cleverage:ui-process:purge-logs command, null to keep them. Can be overridden by process.')
                            ->defaultNull()->min(1)
                        ->end()
                        ->integerNode('file_max_days')
                            ->info('Days after which the log files are deleted by the cleverage:ui-process:purge-logs command, null to keep them. Can be overridden by process.')
                            ->defaultNull()->min(1)
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addDesignSection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('design')->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('logo_path')
                            ->info('Path of the logo displayed in the dashboard, relative to the public directory.')
                            ->defaultValue('bundles/cleverageuiprocess/logo.jpg')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addNotificationSection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('notification')->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Notify the end of the process executions (requires symfony/notifier). Can be overridden by process.')
                            ->defaultFalse()
                        ->end()
                        ->arrayNode('statuses')
                            ->info('Ends of process executions to notify.')
                            ->defaultValue([NotificationTrigger::Failed->value, NotificationTrigger::FinishWithReport->value])
                            ->enumPrototype()->values(NotificationTrigger::values())->end()
                        ->end()
                        ->arrayNode('channels')
                            ->info('Notifier channels (e.g. "chat/slack", "email"); the channel policy of the notifier if empty.')
                            ->scalarPrototype()->end()
                        ->end()
                        ->arrayNode('recipients')
                            ->info('Recipients of the notifications; the admin recipients of the notifier if empty.')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('email')->defaultNull()->end()
                                    ->scalarNode('phone')->defaultNull()->end()
                                ->end()
                                ->validate()
                                    ->ifTrue(static fn (array $recipient): bool => null === $recipient['email'] && null === $recipient['phone'])
                                    ->thenInvalid('A notification recipient must have an "email" or a "phone".')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addProcessExecutionSection(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->arrayNode('process_execution')->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('heartbeat_interval')
                            ->info('Seconds between two updates of the heartbeat of a running process execution (and checks of its stop request).')
                            ->defaultValue(5)->min(1)
                        ->end()
                        ->integerNode('stale_after')
                            ->info('Seconds without heartbeat after which a started process execution is considered as not responding.')
                            ->defaultValue(900)->min(1)
                        ->end()
                        ->scalarNode('entity_manager')
                            ->info('Name of the Doctrine entity manager writing the process executions, their logs and their heartbeat (null: the default one, shared with the process tasks). An entity manager on a connection of its own, mapping the entities of the bundle, isolates them from the transactions and the unbuffered queries of the tasks.')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addEntitiesSection(ArrayNodeDefinition $node): void
    {
        $entities = $node
            ->children()
                ->arrayNode('entities')
                    ->info('Classes of the entities: an entity of the application can override an entity of the bundle by extending it (see the "Override the entities" page of the reference).')
                    ->addDefaultsIfNotSet()
                    ->children();
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $bundleClass = $entity['class'];
            $entities
                ->arrayNode($key)->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('class')
                            ->info(\sprintf('Class of the entity: %s, or an entity of the application extending it (its table, "%s", is kept).', $bundleClass, $entity['table']))
                            ->defaultValue($bundleClass)
                            ->cannotBeEmpty()
                            ->validate()
                                ->always(static fn (mixed $class): string => self::validateEntityClass($class, $bundleClass))
                            ->end()
                        ->end()
                    ->end()
                ->end();
        }
    }

    /**
     * An overriding class must extend the class of the bundle, and be instantiable with the constructor arguments of
     * the class of the bundle (number and types, by position): the bundle creates the process executions, log records and users itself. Checked when
     * the container is compiled; its mapping is checked by the EntitiesCacheWarmer. Not an InvalidConfigurationException:
     * the other exceptions are given the path of the option.
     *
     * @param class-string $bundleClass
     */
    private static function validateEntityClass(mixed $class, string $bundleClass): string
    {
        if (!\is_string($class) || !class_exists($class)) {
            throw new \InvalidArgumentException(\sprintf('The class "%s" does not exist.', \is_string($class) ? $class : get_debug_type($class)));
        }
        $class = ltrim($class, '\\');
        if ($class === $bundleClass) {
            return $class;
        }
        if (!is_subclass_of($class, $bundleClass)) {
            throw new \InvalidArgumentException(\sprintf('The class "%s" must extend "%s".', $class, $bundleClass));
        }
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new \InvalidArgumentException(\sprintf('The class "%s" must be instantiable (not abstract, public constructor).', $class));
        }
        $constructor = $reflection->getConstructor();
        $bundleParameters = (new \ReflectionClass($bundleClass))->getConstructor()?->getParameters() ?? [];
        $required = $constructor?->getNumberOfRequiredParameters() ?? 0;
        if ($required > \count($bundleParameters)) {
            throw new \InvalidArgumentException(\sprintf('The constructor of "%s" must not require more arguments than the one of "%s" (%d): the bundle creates the instances of the entity with them.', $class, $bundleClass, \count($bundleParameters)));
        }
        $parameters = $constructor?->getParameters() ?? [];
        $last = end($parameters);
        foreach ($bundleParameters as $position => $bundleParameter) {
            // An argument beyond the parameters is ignored, unless the last one is variadic
            $parameter = $parameters[$position] ?? (false !== $last && $last->isVariadic() ? $last : null);
            if (null !== $parameter && !self::acceptsType($parameter->getType(), $bundleParameter->getType())) {
                throw new \InvalidArgumentException(\sprintf('The argument #%d ($%s) of the constructor of "%s" must accept the type of the argument #%d ($%s) of the constructor of "%s" (%s): the bundle creates the instances of the entity with the arguments of the class of the bundle.', $position + 1, $parameter->getName(), $class, $position + 1, $bundleParameter->getName(), $bundleClass, $bundleParameter->getType() ?? 'mixed'));
            }
        }

        return $class;
    }

    /**
     * Whether a parameter of the given type accepts every value of the given type of the class of the bundle. A subclass
     * of an entity of the bundle is accepted for this entity: the bundle passes its configured class, checked once all
     * the classes are known (see validateEntityConstructors()).
     */
    private static function acceptsType(?\ReflectionType $type, ?\ReflectionType $bundleType): bool
    {
        if (!$type instanceof \ReflectionType) {
            return true;
        }
        $alternatives = self::getTypeAlternatives($type);
        if (\in_array(['mixed'], $alternatives, true)) {
            return true;
        }
        if (!$bundleType instanceof \ReflectionType) {
            return false;
        }
        foreach (self::getTypeAlternatives($bundleType) as [$bundleName]) {
            $isClass = class_exists($bundleName) || interface_exists($bundleName);
            $isEntity = \in_array($bundleName, array_column(EntityClasses::ENTITIES, 'class'), true);
            $accepts = static fn (string $name): bool => $name === $bundleName
                || ('iterable' === $name && 'array' === $bundleName)
                || ($isClass && ('object' === $name || is_a($bundleName, $name, true)))
                || ($isEntity && is_subclass_of($name, $bundleName));
            // An intersection type accepts the value when each of its types does
            if (!array_any($alternatives, static fn (array $names): bool => array_all($names, $accepts))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<list<string>> the types of a union, each one as the list of the types of an intersection, "null"
     *                            included when the type is nullable
     */
    private static function getTypeAlternatives(\ReflectionType $type): array
    {
        $alternatives = [];
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $subType) {
            $alternatives[] = $subType instanceof \ReflectionIntersectionType
                ? array_values(array_map(static fn (\ReflectionNamedType $part): string => $part->getName(), $subType->getTypes()))
                : [$subType instanceof \ReflectionNamedType ? $subType->getName() : (string) $subType];
        }
        if ($type->allowsNull() && !\in_array(['null'], $alternatives, true) && !\in_array(['mixed'], $alternatives, true)) {
            $alternatives[] = ['null'];
        }

        return $alternatives;
    }

    /**
     * A constructor parameter typed with a subclass of an entity of the bundle (accepted by validateEntityClass()) must
     * accept the configured class of this entity: the one the bundle passes (e.g. the process execution of a log record).
     *
     * @param array<class-string, class-string> $classes the configured class, by class of the bundle
     */
    private function validateEntityConstructors(array $classes): void
    {
        $keys = array_combine(array_column(EntityClasses::ENTITIES, 'class'), array_keys(EntityClasses::ENTITIES));
        foreach ($classes as $bundleClass => $class) {
            if ($class === $bundleClass) {
                continue;
            }
            $parameters = (new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
            $last = end($parameters);
            foreach ((new \ReflectionClass($bundleClass))->getConstructor()?->getParameters() ?? [] as $position => $bundleParameter) {
                $bundleType = $bundleParameter->getType();
                $parameter = $parameters[$position] ?? (false !== $last && $last->isVariadic() ? $last : null);
                if (!$bundleType instanceof \ReflectionNamedType || !isset($classes[$bundleType->getName()]) || !$parameter instanceof \ReflectionParameter) {
                    continue;
                }
                $configured = $classes[$bundleType->getName()];
                $type = $parameter->getType();
                $accepted = !$type instanceof \ReflectionType || array_any(
                    self::getTypeAlternatives($type),
                    static fn (array $names): bool => array_all($names, static fn (string $name): bool => 'mixed' === $name || 'object' === $name || is_a($configured, $name, true)),
                );
                if (!$accepted) {
                    throw new InvalidConfigurationException(\sprintf('Invalid configuration for path "%s.entities.%s.class": the argument #%d ($%s) of the constructor of "%s" (%s) must accept the configured class of "%s" (option "%s.entities.%s.class"), "%s": the bundle creates the instances of the entity with it.', $this->extensionAlias, $keys[$bundleClass], $position + 1, $parameter->getName(), $class, (string) $type, $bundleType->getName(), $this->extensionAlias, $keys[$bundleType->getName()], $configured));
                }
            }
        }
    }

    /**
     * The configured classes of the entities, given to the services creating or querying them.
     *
     * @param array<string, array{class: class-string}> $entities
     */
    private function configureEntities(ContainerBuilder $container, array $entities): void
    {
        $classes = [];
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $classes[$entity['class']] = $entities[$key]['class'];
        }
        $this->validateEntityConstructors($classes);
        $container->setParameter(EntitiesPass::PARAMETER, $classes);
        $container->getDefinition('cleverage_ui_process.entity_classes')->replaceArgument(0, $classes);
        $container->getDefinition('cleverage_ui_process.cache_warmer.entities')->replaceArgument(1, $classes);

        $container->getDefinition('cleverage_ui_process.event_subscriber.process')
            ->setArgument('$processExecutionClass', $classes[ProcessExecution::class]);
        $container->getDefinition('cleverage_ui_process.monolog_handler.doctrine_process')
            ->addMethodCall('setLogRecordClass', [$classes[LogRecord::class]]);
        $container->getDefinition('cleverage_ui_process.command.user_create')
            ->setArgument('$userClass', $classes[User::class]);
        $container->getDefinition('cleverage_ui_process.security.http_process_execution_authenticator')
            ->setArgument('$userClass', $classes[User::class]);
        $container->getDefinition(UserCrudController::class)
            ->setArgument('$userClass', $classes[User::class]);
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
                throw new InvalidConfigurationException(\sprintf('Invalid configuration for path "%s.logs.%s": invalid Monolog level %s, use one of: %s.', $this->extensionAlias, $option, json_encode($level), implode(', ', Level::NAMES)));
            }
        }
    }

    /**
     * The "security.configure_firewall" option, read before the bundle configuration is processed: the last value
     * defined wins, as when it is processed.
     */
    private function isFirewallConfigured(ContainerBuilder $container): bool
    {
        $configureFirewall = true;
        foreach ($container->getExtensionConfig($this->extensionAlias) as $config) {
            if (!\is_array($config) || !\is_array($config['security'] ?? null) || !\array_key_exists('configure_firewall', $config['security'])) {
                continue;
            }
            $configureFirewall = $config['security']['configure_firewall'];
            if (!\is_bool($configureFirewall)) {
                throw new InvalidConfigurationException(\sprintf('The "%s.security.configure_firewall" option must be a boolean, "%s" given: parameters and environment variables are not supported, as it is read before they are resolved.', $this->extensionAlias, get_debug_type($configureFirewall)));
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
                'enable_csrf' => true,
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
                'enable_csrf' => true,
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
                            // Resolved to the configured class of the user (resolve_target_entities)
                            'class' => UserInterface::class,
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
}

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

namespace CleverAge\UiProcessBundle\DependencyInjection\Compiler;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\EventListener\OverriddenEntityListener;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Wires the configured classes of the entities (option "cleverage_ui_process.entities") into Doctrine:
 *
 * - the metadata driver of each entity manager is decorated by the OverridableEntitiesDriver;
 * - the interfaces of the entities are resolved to the configured classes (resolve_target_entities, for all the
 *   entity managers), as with the "doctrine.orm.resolve_target_entities" option;
 * - the OverriddenEntityListener rejects the overridden classes of the bundle, when an entity is overridden.
 *
 * Runs before the registration of the Doctrine event listeners (RegisterEventListenersAndSubscribersPass).
 *
 * @internal
 */
final readonly class EntitiesPass implements CompilerPassInterface
{
    public const string PARAMETER = 'cleverage_ui_process.entities';
    public const string RESOLVE_TARGET_ENTITY_LISTENER = 'doctrine.orm.listeners.resolve_target_entity';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PARAMETER) || !$container->hasParameter('doctrine.entity_managers')) {
            return;
        }
        /** @var array<class-string, class-string> $classes */
        $classes = $container->getParameter(self::PARAMETER);
        /** @var array<string, string> $entityManagers */
        $entityManagers = $container->getParameter('doctrine.entity_managers');

        foreach (array_keys($entityManagers) as $name) {
            $driver = \sprintf('doctrine.orm.%s_metadata_driver', $name);
            if (!$container->has($driver)) {
                continue;
            }
            $container->register(\sprintf('cleverage_ui_process.doctrine.%s_metadata_driver', $name), OverridableEntitiesDriver::class)
                ->setDecoratedService($driver)
                ->setArguments([new Reference('.inner'), $classes]);
        }

        if ($container->hasDefinition(self::RESOLVE_TARGET_ENTITY_LISTENER)) {
            $listener = $container->getDefinition(self::RESOLVE_TARGET_ENTITY_LISTENER);
            foreach (EntityClasses::ENTITIES as $entity) {
                $listener->addMethodCall('addResolveTargetEntity', [$entity['interface'], $classes[$entity['class']], []]);
            }
            // Already registered when the application configures resolve_target_entities
            if (!$listener->hasTag('doctrine.event_listener')) {
                $listener
                    ->addTag('doctrine.event_listener', ['event' => Events::loadClassMetadata])
                    ->addTag('doctrine.event_listener', ['event' => Events::onClassMetadataNotFound]);
            }
        }

        $overridden = array_filter($classes, static fn (string $class, string $bundleClass): bool => $class !== $bundleClass, \ARRAY_FILTER_USE_BOTH);
        if ([] !== $overridden) {
            $container->register('cleverage_ui_process.doctrine.overridden_entity_listener', OverriddenEntityListener::class)
                ->setArguments([$overridden])
                ->addTag('doctrine.event_listener', ['event' => Events::prePersist])
                ->addTag('doctrine.event_listener', ['event' => Events::postLoad]);
        }
    }
}

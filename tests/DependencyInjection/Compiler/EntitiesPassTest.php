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

namespace CleverAge\UiProcessBundle\Tests\DependencyInjection\Compiler;

use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\EventListener\OverriddenEntityListener;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface;
use CleverAge\UiProcessBundle\Entity\UserInterface;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\OfflineEntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(EntitiesPass::class)]
#[UsesClass(EntityClasses::class)]
class EntitiesPassTest extends TestCase
{
    public function testDefaultEntities(): void
    {
        $container = $this->createContainer(OfflineEntityManager::getClasses());

        (new EntitiesPass())->process($container);

        foreach (['default', 'process_ui'] as $name) {
            $driver = $container->getDefinition(\sprintf('cleverage_ui_process.doctrine.%s_metadata_driver', $name));
            self::assertSame(OverridableEntitiesDriver::class, $driver->getClass());
            self::assertSame([\sprintf('doctrine.orm.%s_metadata_driver', $name), null, 0], $driver->getDecoratedService());
            self::assertEquals([new Reference('.inner'), OfflineEntityManager::getClasses()], $driver->getArguments());
        }

        $listener = $container->getDefinition(EntitiesPass::RESOLVE_TARGET_ENTITY_LISTENER);
        self::assertContains(['addResolveTargetEntity', [ProcessExecutionInterface::class, ProcessExecution::class, []]], $listener->getMethodCalls());
        self::assertSame([['event' => Events::loadClassMetadata], ['event' => Events::onClassMetadataNotFound]], $listener->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition('cleverage_ui_process.doctrine.overridden_entity_listener'));
    }

    public function testOverriddenEntity(): void
    {
        $classes = OfflineEntityManager::getClasses(['process_execution' => TestProcessExecution::class]);
        $container = $this->createContainer($classes);
        // The application configures resolve_target_entities: already registered as a listener
        $container->getDefinition(EntitiesPass::RESOLVE_TARGET_ENTITY_LISTENER)
            ->addMethodCall('addResolveTargetEntity', ['App\Entity\CustomerInterface', 'App\Entity\Customer', []])
            ->addTag('doctrine.event_listener', ['event' => Events::loadClassMetadata])
            ->addTag('doctrine.event_listener', ['event' => Events::onClassMetadataNotFound]);

        (new EntitiesPass())->process($container);

        $listener = $container->getDefinition(EntitiesPass::RESOLVE_TARGET_ENTITY_LISTENER);
        self::assertContains(['addResolveTargetEntity', [ProcessExecutionInterface::class, TestProcessExecution::class, []]], $listener->getMethodCalls());
        self::assertContains(['addResolveTargetEntity', ['App\Entity\CustomerInterface', 'App\Entity\Customer', []]], $listener->getMethodCalls());
        self::assertCount(2, $listener->getTag('doctrine.event_listener'));

        $guard = $container->getDefinition('cleverage_ui_process.doctrine.overridden_entity_listener');
        self::assertSame(OverriddenEntityListener::class, $guard->getClass());
        self::assertSame([[ProcessExecution::class => TestProcessExecution::class]], $guard->getArguments());
        self::assertSame([['event' => Events::prePersist], ['event' => Events::postLoad]], $guard->getTag('doctrine.event_listener'));
    }

    public function testWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(EntitiesPass::PARAMETER, OfflineEntityManager::getClasses());

        (new EntitiesPass())->process($container);

        self::assertFalse($container->hasDefinition('cleverage_ui_process.doctrine.default_metadata_driver'));
    }

    public function testEntityManagerWithoutMetadataDriver(): void
    {
        $container = $this->createContainer(OfflineEntityManager::getClasses());
        $container->setParameter('doctrine.entity_managers', ['default' => 'doctrine.orm.default_entity_manager', 'other' => 'doctrine.orm.other_entity_manager']);

        (new EntitiesPass())->process($container);

        self::assertFalse($container->hasDefinition('cleverage_ui_process.doctrine.other_metadata_driver'));
        self::assertContains(['addResolveTargetEntity', [UserInterface::class, \CleverAge\UiProcessBundle\Entity\User::class, []]], $container->getDefinition(EntitiesPass::RESOLVE_TARGET_ENTITY_LISTENER)->getMethodCalls());
    }

    /**
     * @param array<class-string, class-string> $classes
     */
    private function createContainer(array $classes): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(EntitiesPass::PARAMETER, $classes);
        $container->setParameter('doctrine.entity_managers', ['default' => 'doctrine.orm.default_entity_manager', 'process_ui' => 'doctrine.orm.process_ui_entity_manager']);
        $container->setDefinition('doctrine.orm.default_metadata_driver', new Definition(MappingDriverChain::class));
        $container->setDefinition('doctrine.orm.process_ui_metadata_driver', new Definition(MappingDriverChain::class));
        $container->setDefinition(EntitiesPass::RESOLVE_TARGET_ENTITY_LISTENER, new Definition(ResolveTargetEntityListener::class));

        return $container;
    }
}

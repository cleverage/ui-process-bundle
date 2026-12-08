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

namespace CleverAge\UiProcessBundle\Tests\Functional;

use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\EventListener\OverriddenEntityListener;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Notifier\ProcessExecutionNotification;
use CleverAge\UiProcessBundle\Notifier\ProcessExecutionNotifier;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\StopChecker\ProcessExecutionStopChecker;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The process executions, their logs and their heartbeat written with the entity manager given by its name
 * (process_execution.entity_manager): the default one of the test application, by its name.
 */
#[CoversClass(ProcessExecutionRepository::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(ProcessExecutionNotifier::class)]
#[UsesClass(ProcessExecutionEndedEvent::class)]
#[CoversClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(ProcessExecution::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(ProcessExecutionNotification::class)]
#[UsesClass(ProcessExecutionStopChecker::class)]
#[UsesClass(EntitiesCacheWarmer::class)]
#[UsesClass(EntitiesPass::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverriddenEntityListener::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
class ProcessExecutionEntityManagerTest extends FunctionalTestCase
{
    public function testProcessExecutionWrittenWithTheEntityManager(): void
    {
        $this->createTestClient(['cleverage_ui_process' => ['process_execution' => ['entity_manager' => 'default']]]);
        /** @var ProcessManager $processManager */
        $processManager = static::getContainer()->get('cleverage_process.manager.process');
        $processManager->execute('test.process');

        self::assertSame(
            ['finish'],
            $this->getEntityManager()->getConnection()->fetchFirstColumn('SELECT status FROM process_execution')
        );
        /** @var ProcessExecutionRepository $repository */
        $repository = static::getContainer()->get('cleverage_ui_process.repository.process_execution');
        $managerName = new \ReflectionProperty(ProcessExecutionRepository::class, 'managerName');
        self::assertSame('default', $managerName->getValue($repository));
    }

    /**
     * With the entities overridden by the ones of the test application, mapped in this entity manager.
     */
    public function testOverriddenProcessExecutionWrittenWithTheEntityManager(): void
    {
        $this->createTestClient(TestKernel::overrideEntities(['cleverage_ui_process' => ['process_execution' => ['entity_manager' => 'default']]]));
        /** @var ProcessManager $processManager */
        $processManager = static::getContainer()->get('cleverage_process.manager.process');
        $processManager->execute('test.process');

        /** @var ProcessExecutionRepository $repository */
        $repository = static::getContainer()->get('cleverage_ui_process.repository.process_execution');
        $this->getEntityManager()->clear();
        $executions = $repository->findAll();
        self::assertCount(1, $executions);
        self::assertInstanceOf(TestProcessExecution::class, $executions[0]);
        self::assertSame('finish', $executions[0]->status->value);
    }
}

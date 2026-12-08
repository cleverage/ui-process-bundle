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

namespace CleverAge\UiProcessBundle\Tests\Doctrine\EventListener;

use CleverAge\UiProcessBundle\Doctrine\EventListener\OverriddenEntityListener;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OverriddenEntityListener::class)]
#[UsesClass(ProcessExecution::class)]
class OverriddenEntityListenerTest extends TestCase
{
    public function testTheOverridingClassIsAccepted(): void
    {
        $listener = new OverriddenEntityListener([ProcessExecution::class => TestProcessExecution::class]);
        $entity = new TestProcessExecution('test.process', 'test.log');
        $entityManager = self::createStub(EntityManagerInterface::class);

        $listener->prePersist(new PrePersistEventArgs($entity, $entityManager));
        $listener->postLoad(new PostLoadEventArgs($entity, $entityManager));

        $this->addToAssertionCount(1);
    }

    public function testTheOverriddenClassIsRejectedWhenPersisted(): void
    {
        $listener = new OverriddenEntityListener([ProcessExecution::class => TestProcessExecution::class]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" entity is overridden by "%s" (cleverage_ui_process.entities option)', ProcessExecution::class, TestProcessExecution::class));
        $listener->prePersist(new PrePersistEventArgs(new ProcessExecution('test.process', 'test.log'), self::createStub(EntityManagerInterface::class)));
    }

    public function testTheOverriddenClassIsRejectedWhenLoaded(): void
    {
        $listener = new OverriddenEntityListener([ProcessExecution::class => TestProcessExecution::class]);

        $this->expectException(\LogicException::class);
        $listener->postLoad(new PostLoadEventArgs(new ProcessExecution('test.process', 'test.log'), self::createStub(EntityManagerInterface::class)));
    }
}

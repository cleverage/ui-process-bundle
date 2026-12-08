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

namespace CleverAge\UiProcessBundle\Tests\Doctrine;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntityClasses::class)]
class EntityClassesTest extends TestCase
{
    protected function tearDown(): void
    {
        // The current classes are static: back to the classes of the bundle for the other tests
        (new EntityClasses([]))->register();
    }

    public function testGet(): void
    {
        $classes = new EntityClasses([ProcessExecution::class => TestProcessExecution::class, User::class => User::class]);

        self::assertSame(TestProcessExecution::class, $classes->get(ProcessExecution::class));
        self::assertSame(User::class, $classes->get(User::class));
        // Not configured: the class itself
        self::assertSame(\stdClass::class, $classes->get(\stdClass::class));
    }

    public function testCurrent(): void
    {
        (new EntityClasses([]))->register();
        self::assertSame(ProcessExecution::class, EntityClasses::current(ProcessExecution::class));

        (new EntityClasses([ProcessExecution::class => TestProcessExecution::class]))->register();
        self::assertSame(TestProcessExecution::class, EntityClasses::current(ProcessExecution::class));
        self::assertSame(User::class, EntityClasses::current(User::class));

        // The last container registered wins
        (new EntityClasses([ProcessExecution::class => ProcessExecution::class]))->register();
        self::assertSame(ProcessExecution::class, EntityClasses::current(ProcessExecution::class));
    }
}

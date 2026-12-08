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

use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\LogRecord as TestLogRecord;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessSchedule as TestProcessSchedule;
use CleverAge\UiProcessBundle\Tests\App\Entity\User as TestUser;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\ColumnProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\MappedSuperclassProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\TableProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\OfflineEntityManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntitiesCacheWarmer::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
class EntitiesCacheWarmerTest extends TestCase
{
    private const array OVERRIDES = [
        'user' => TestUser::class,
        'process_execution' => TestProcessExecution::class,
        'log_record' => TestLogRecord::class,
        'process_schedule' => TestProcessSchedule::class,
    ];

    public function testNotOptional(): void
    {
        self::assertFalse((new EntitiesCacheWarmer(self::createStub(ManagerRegistry::class), []))->isOptional());
    }

    public function testDefaultEntities(): void
    {
        $this->warmUp([], OfflineEntityManager::create(mapTestEntities: false, mapInvalidEntities: false));
    }

    /**
     * The overriding entities of the test application include an association override (bidirectional association of
     * the log records): the fields and associations of the classes of the bundle are given to them first.
     */
    public function testOverridingEntities(): void
    {
        $this->warmUp(self::OVERRIDES, OfflineEntityManager::create(self::OVERRIDES, mapInvalidEntities: false));
    }

    /**
     * An entity manager mapping an overriding entity without the entities of the bundle (the inherited fields would be
     * missing).
     */
    public function testOverridingClassMappedWithoutTheBundle(): void
    {
        $entityManager = OfflineEntityManager::create(self::OVERRIDES, mapInvalidEntities: false);
        $chain = new MappingDriverChain();
        $chain->addDriver(new AttributeDriver([__DIR__.'/../App/Entity']), 'CleverAge\UiProcessBundle\Tests\App');
        $entityManager->getConfiguration()->setMetadataDriverImpl(new OverridableEntitiesDriver($chain, OfflineEntityManager::getClasses(self::OVERRIDES)));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "default" entity manager maps the "%s" class of the "cleverage_ui_process.entities.user.class" option, but not the entities of the CleverAge UiProcessBundle', TestUser::class));
        $this->warmUp(self::OVERRIDES, $entityManager);
    }

    public function testOverriddenColumn(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage(\sprintf('The entity "%s" overriding "%s" overrides the mapping of the "code" field (column "code")', ColumnProcessExecution::class, ProcessExecution::class));
        $overrides = ['process_execution' => ColumnProcessExecution::class];
        $this->warmUp($overrides, OfflineEntityManager::create($overrides, mapTestEntities: false));
    }

    /**
     * An entity manager not mapping the entities of the bundle (e.g. an entity manager of the application) is skipped,
     * as an object manager which is not an entity manager.
     */
    public function testEntityManagerNotMappingTheBundle(): void
    {
        $entityManager = OfflineEntityManager::create(self::OVERRIDES, mapInvalidEntities: false);
        $entityManager->getConfiguration()->setMetadataDriverImpl(new MappingDriverChain());

        $this->warmUp(self::OVERRIDES, $entityManager, self::createStub(ObjectManager::class));
    }

    public function testOverridingClassNotMappedInTheEntityManager(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" class of the "cleverage_ui_process.entities.process_execution.class" option is not mapped as an entity by the "default" entity manager', TestProcessExecution::class));
        $overrides = ['process_execution' => TestProcessExecution::class];
        $this->warmUp($overrides, OfflineEntityManager::create($overrides, mapTestEntities: false, mapInvalidEntities: false));
    }

    public function testOverridingClassMappedAsAMappedSuperclass(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" class of the "cleverage_ui_process.entities.process_execution.class" option is not mapped as an entity', MappedSuperclassProcessExecution::class));
        $overrides = ['process_execution' => MappedSuperclassProcessExecution::class];
        $this->warmUp($overrides, OfflineEntityManager::create($overrides, mapTestEntities: false));
    }

    public function testInvalidOverridingEntity(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('declares the table "my_process_execution"');
        $overrides = ['process_execution' => TableProcessExecution::class];
        $this->warmUp($overrides, OfflineEntityManager::create($overrides, mapTestEntities: false));
    }

    public function testEntityExtendingAClassOfTheBundleWithoutConfiguration(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('of the CleverAge UiProcessBundle, which is not overridden by this class');
        $this->warmUp([], OfflineEntityManager::create(mapInvalidEntities: false));
    }

    /**
     * @param array<string, class-string> $overrides
     */
    private function warmUp(array $overrides, EntityManager $entityManager, ?ObjectManager $other = null): void
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn(array_filter(['default' => $entityManager, 'other' => $other]));

        self::assertSame([], (new EntitiesCacheWarmer($registry, OfflineEntityManager::getClasses($overrides)))->warmUp(sys_get_temp_dir()));
    }
}

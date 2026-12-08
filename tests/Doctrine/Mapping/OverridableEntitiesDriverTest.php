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

namespace CleverAge\UiProcessBundle\Tests\Doctrine\Mapping;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Tests\App\Entity\LogRecord as TestLogRecord;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessSchedule as TestProcessSchedule;
use CleverAge\UiProcessBundle\Tests\App\Entity\User as TestUser;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\AbstractIndexProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\AttributeOverrideProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\ColumnProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\IndexProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\IntermediateColumnProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\IntermediateIndexProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\JoinColumnLogRecord;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\SameTableProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\SchemaProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\InvalidEntity\TableProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\OfflineEntityManager;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\DefaultNamingStrategy;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The entities of the bundle, by default and overridden by the entities of the test application (tests/App/Entity),
 * on the PostgreSQL platform with sequences (the sequence names come from the table names) and on the other supported
 * platforms.
 */
#[CoversClass(OverridableEntitiesDriver::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(LogRecord::class)]
#[UsesClass(ProcessExecution::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(User::class)]
class OverridableEntitiesDriverTest extends TestCase
{
    private const array OVERRIDES = [
        'user' => TestUser::class,
        'process_execution' => TestProcessExecution::class,
        'log_record' => TestLogRecord::class,
        'process_schedule' => TestProcessSchedule::class,
    ];

    /** Additional column of each test entity */
    private const array COLUMNS = [
        'process_user' => 'department',
        'process_execution' => 'origin',
        'log_record' => 'host',
        'process_schedule' => 'comment',
    ];

    /**
     * @return iterable<string, array{NamingStrategy}>
     */
    public static function provideNamingStrategies(): iterable
    {
        yield 'default' => [new DefaultNamingStrategy()];
        yield 'underscore_number_aware' => [new UnderscoreNamingStrategy(\CASE_LOWER)];
    }

    #[DataProvider('provideNamingStrategies')]
    public function testEntitiesOfTheBundleByDefault(NamingStrategy $namingStrategy): void
    {
        $entityManager = OfflineEntityManager::create(namingStrategy: $namingStrategy, mapTestEntities: false);

        foreach (EntityClasses::ENTITIES as $entity) {
            $metadata = $entityManager->getClassMetadata($entity['class']);
            self::assertFalse($metadata->isMappedSuperclass, $entity['class']);
            self::assertSame($entity['table'], $metadata->getTableName());
            self::assertSame($entity['table'].'_id_seq', $metadata->sequenceGeneratorDefinition['sequenceName'] ?? null);
        }
        self::assertSame(ProcessExecution::class, $entityManager->getClassMetadata(LogRecord::class)->getAssociationMapping('processExecution')->targetEntity);
    }

    #[DataProvider('provideNamingStrategies')]
    public function testOverridingEntities(NamingStrategy $namingStrategy): void
    {
        $entityManager = OfflineEntityManager::create(self::OVERRIDES, $namingStrategy);

        foreach (EntityClasses::ENTITIES as $key => $entity) {
            self::assertTrue($entityManager->getClassMetadata($entity['class'])->isMappedSuperclass, $entity['class']);
            $metadata = $entityManager->getClassMetadata(self::OVERRIDES[$key]);
            self::assertFalse($metadata->isMappedSuperclass);
            // The table of the bundle, and the sequence named after it
            self::assertSame($entity['table'], $metadata->getTableName());
            self::assertNull($metadata->getSchemaName());
            self::assertSame($entity['table'].'_id_seq', $metadata->sequenceGeneratorDefinition['sequenceName'] ?? null);
            self::assertSame(self::COLUMNS[$entity['table']], $metadata->getColumnName(self::COLUMNS[$entity['table']]));
        }
        self::assertArrayHasKey('idx_process_execution_code_start_date', $entityManager->getClassMetadata(TestProcessExecution::class)->table['indexes'] ?? []);
        $association = $entityManager->getClassMetadata(TestLogRecord::class)->getAssociationMapping('processExecution');
        self::assertInstanceOf(ManyToOneAssociationMapping::class, $association);
        self::assertSame(TestProcessExecution::class, $association->targetEntity);
        self::assertSame('process_execution_id', $association->joinColumns[0]->name);
        self::assertSame('CASCADE', $association->joinColumns[0]->onDelete);
        // Made bidirectional by an association override, keeping the join column of the bundle
        self::assertSame('logRecords', $association->inversedBy);
    }

    /**
     * @return iterable<string, array{array{driver: 'pdo_pgsql'|'pdo_mysql', serverVersion: string}, array<class-string<\Doctrine\DBAL\Platforms\AbstractPlatform>, ClassMetadata::GENERATOR_TYPE_*>, NamingStrategy}>
     */
    public static function provideSchemas(): iterable
    {
        foreach (self::provideNamingStrategies() as $name => [$namingStrategy]) {
            yield 'PostgreSQL, sequences, '.$name => [['driver' => 'pdo_pgsql', 'serverVersion' => '17'], [PostgreSQLPlatform::class => ClassMetadata::GENERATOR_TYPE_SEQUENCE], $namingStrategy];
            yield 'PostgreSQL, identity, '.$name => [['driver' => 'pdo_pgsql', 'serverVersion' => '17'], [PostgreSQLPlatform::class => ClassMetadata::GENERATOR_TYPE_IDENTITY], $namingStrategy];
            yield 'MySQL, '.$name => [['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0'], [], $namingStrategy];
            yield 'MariaDB, '.$name => [['driver' => 'pdo_mysql', 'serverVersion' => '11.4.0-MariaDB'], [], $namingStrategy];
        }
    }

    /**
     * The schema of the overriding entities only adds their columns to the schema of the bundle.
     *
     * @param array{driver: 'pdo_pgsql'|'pdo_mysql', serverVersion: string}                                   $connection
     * @param array<class-string<\Doctrine\DBAL\Platforms\AbstractPlatform>, ClassMetadata::GENERATOR_TYPE_*> $preferences
     */
    #[DataProvider('provideSchemas')]
    public function testTheOverridingSchemaOnlyAddsColumns(array $connection, array $preferences, NamingStrategy $namingStrategy): void
    {
        $default = OfflineEntityManager::create([], $namingStrategy, $connection, $preferences, false, false);
        $overriding = OfflineEntityManager::create(self::OVERRIDES, $namingStrategy, $connection, $preferences, mapInvalidEntities: false);

        $platform = $default->getConnection()->getDatabasePlatform();
        $diff = (new Comparator($platform))->compareSchemas($this->getSchema($default), $this->getSchema($overriding));
        $sql = $platform->getAlterSchemaSQL($diff);

        self::assertCount(4, $sql, implode("\n", $sql));
        foreach ($sql as $statement) {
            self::assertMatchesRegularExpression('/^ALTER TABLE (process_user ADD department|process_execution ADD origin|log_record ADD host|process_schedule ADD comment) /', $statement);
        }
    }

    public function testAnEntityExtendingAClassOfTheBundleMustBeConfigured(): void
    {
        $entityManager = OfflineEntityManager::create();

        $this->expectException(MappingException::class);
        $this->expectExceptionMessage(\sprintf('The entity "%s" extends "%s" of the CleverAge UiProcessBundle, which is not overridden by this class: set it in the "cleverage_ui_process.entities.process_execution.class" option (configured class: "%s").', TestProcessExecution::class, ProcessExecution::class, ProcessExecution::class));
        $entityManager->getClassMetadata(TestProcessExecution::class);
    }

    /**
     * @return iterable<string, array{0: class-string, 1: string, 2?: string}>
     */
    public static function provideInvalidOverrides(): iterable
    {
        yield 'other table' => [TableProcessExecution::class, \sprintf('The entity "%s" overriding "%s" declares the table "my_process_execution": the table of an overriding entity is the one of the bundle, "process_execution".', TableProcessExecution::class, ProcessExecution::class)];
        yield 'schema' => [SchemaProcessExecution::class, \sprintf('The entity "%s" overriding "%s" declares the schema "ui"', SchemaProcessExecution::class, ProcessExecution::class)];
        yield 'renamed column' => [ColumnProcessExecution::class, \sprintf('The entity "%s" overriding "%s" overrides the mapping of the "code" field (column "code")', ColumnProcessExecution::class, ProcessExecution::class)];
        yield 'attribute override' => [AttributeOverrideProcessExecution::class, \sprintf('The entity "%s" overriding "%s" overrides the mapping of the "code" field (column "code")', AttributeOverrideProcessExecution::class, ProcessExecution::class)];
        yield 'index of the bundle' => [IndexProcessExecution::class, \sprintf('The class "%s" extending "%s" declares the "IDX_PROCESS_EXECUTION_CODE" index, named as the "idx_process_execution_code" index of the bundle', IndexProcessExecution::class, ProcessExecution::class)];
        yield 'column overridden by an intermediate mapped superclass' => [IntermediateColumnProcessExecution::class, \sprintf('The entity "%s" overriding "%s" overrides the mapping of the "code" field (column "code")', IntermediateColumnProcessExecution::class, ProcessExecution::class)];
        yield 'index of the bundle in an intermediate mapped superclass' => [IntermediateIndexProcessExecution::class, \sprintf('The class "%s" extending "%s" declares the "idx_process_execution_code" index, named as the "idx_process_execution_code" index of the bundle', AbstractIndexProcessExecution::class, ProcessExecution::class)];
        yield 'join columns' => [JoinColumnLogRecord::class, \sprintf('The entity "%s" overriding "%s" overrides the join columns of the "processExecution" association', JoinColumnLogRecord::class, LogRecord::class), 'log_record'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideInvalidOverrides')]
    public function testInvalidOverride(string $class, string $message, string $key = 'process_execution'): void
    {
        $entityManager = OfflineEntityManager::create([$key => $class]);

        $this->expectException(MappingException::class);
        $this->expectExceptionMessage($message);
        $entityManager->getClassMetadata($class);
    }

    public function testTheTableOfTheBundleCanBeDeclared(): void
    {
        $entityManager = OfflineEntityManager::create(['process_execution' => SameTableProcessExecution::class]);

        self::assertSame('process_execution', $entityManager->getClassMetadata(SameTableProcessExecution::class)->getTableName());
    }

    private function getSchema(EntityManager $entityManager): Schema
    {
        return (new SchemaTool($entityManager))->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }
}

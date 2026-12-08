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

namespace CleverAge\UiProcessBundle\Tests\App;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use Doctrine\DBAL\Schema\MySQLSchemaManager;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\SchemaConfig;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\DefaultNamingStrategy;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;

/**
 * An entity manager mapping the entities of the bundle (config/doctrine/, with the OverridableEntitiesDriver and the
 * resolve_target_entities of the bundle) and the test entities of tests/App (attributes), on a platform without any
 * database connection: for the metadata and the schema built from them (the current schema of PostgreSQL is not read
 * from the database).
 */
final class OfflineEntityManager
{
    /**
     * @param array<string, class-string>                                            $overrides                     configured class, by key of the "entities" option
     * @param array{driver: 'pdo_pgsql'|'pdo_mysql', serverVersion: string}          $connection                    DBAL connection parameters (PostgreSQL 17 by default)
     * @param array<class-string<AbstractPlatform>, ClassMetadata::GENERATOR_TYPE_*> $identityGenerationPreferences
     */
    public static function create(
        array $overrides = [],
        ?NamingStrategy $namingStrategy = null,
        array $connection = ['driver' => 'pdo_pgsql', 'serverVersion' => '17'],
        array $identityGenerationPreferences = [PostgreSQLPlatform::class => ClassMetadata::GENERATOR_TYPE_SEQUENCE],
        bool $mapTestEntities = true,
        bool $mapInvalidEntities = true,
    ): EntityManager {
        $chain = new MappingDriverChain();
        $chain->addDriver(new SimplifiedXmlDriver([\dirname(__DIR__, 2).'/config/doctrine' => 'CleverAge\UiProcessBundle\Entity']), 'CleverAge\UiProcessBundle\Entity');
        $directories = array_merge($mapTestEntities ? [__DIR__.'/Entity'] : [], $mapInvalidEntities ? [__DIR__.'/InvalidEntity'] : []);
        if ([] !== $directories) {
            $chain->addDriver(new AttributeDriver($directories), 'CleverAge\UiProcessBundle\Tests\App');
        }

        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new OverridableEntitiesDriver($chain, self::getClasses($overrides)));
        $configuration->setNamingStrategy($namingStrategy ?? new DefaultNamingStrategy());
        $configuration->setIdentityGenerationPreferences($identityGenerationPreferences);
        $configuration->setSchemaManagerFactory(new class implements SchemaManagerFactory {
            /**
             * @return AbstractSchemaManager<AbstractPlatform>
             */
            public function createSchemaManager(Connection $connection): AbstractSchemaManager
            {
                $platform = $connection->getDatabasePlatform();
                if ($platform instanceof PostgreSQLPlatform) {
                    return new class($connection, $platform) extends PostgreSQLSchemaManager {
                        public function __construct(Connection $connection, private readonly PostgreSQLPlatform $offlinePlatform)
                        {
                            parent::__construct($connection, $offlinePlatform);
                        }

                        public function createSchemaConfig(): SchemaConfig
                        {
                            return OfflineEntityManager::createSchemaConfig($this->offlinePlatform, 'public');
                        }
                    };
                }
                if ($platform instanceof AbstractMySQLPlatform) {
                    return new class($connection, $platform) extends MySQLSchemaManager {
                        public function __construct(Connection $connection, private readonly AbstractMySQLPlatform $offlinePlatform)
                        {
                            parent::__construct($connection, $offlinePlatform);
                        }

                        public function createSchemaConfig(): SchemaConfig
                        {
                            return OfflineEntityManager::createSchemaConfig($this->offlinePlatform);
                        }
                    };
                }

                return (new DefaultSchemaManagerFactory())->createSchemaManager($connection);
            }
        });
        $configuration->setProxyDir(sys_get_temp_dir());
        $configuration->setProxyNamespace('UiProcessBundleTestProxies');
        if (\PHP_VERSION_ID >= 80400) {
            $configuration->enableNativeLazyObjects(true);
        }

        $resolver = new ResolveTargetEntityListener();
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $resolver->addResolveTargetEntity($entity['interface'], $overrides[$key] ?? $entity['class'], []);
        }
        $eventManager = new EventManager();
        $eventManager->addEventSubscriber($resolver);

        return new EntityManager(DriverManager::getConnection($connection, $configuration), $configuration, $eventManager);
    }

    /**
     * The configuration of the schema, without reading the database (the current schema of PostgreSQL, the default
     * table options of MySQL).
     *
     * @param non-empty-string|null $name
     */
    public static function createSchemaConfig(AbstractPlatform $platform, ?string $name = null): SchemaConfig
    {
        $schemaConfig = new SchemaConfig();
        $schemaConfig->setMaxIdentifierLength($platform->getMaxIdentifierLength());
        if (null !== $name) {
            $schemaConfig->setName($name);
        }

        return $schemaConfig;
    }

    /**
     * @param array<string, class-string> $overrides configured class, by key of the "entities" option
     *
     * @return array<class-string, class-string> configured class, by class of the bundle
     */
    public static function getClasses(array $overrides = []): array
    {
        $classes = [];
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $classes[$entity['class']] = $overrides[$key] ?? $entity['class'];
        }

        return $classes;
    }
}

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

namespace CleverAge\UiProcessBundle\Doctrine\Mapping;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Doctrine\Persistence\Mapping\ClassMetadata as PersistenceClassMetadata;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;

/**
 * Decorates the metadata driver of each entity manager, as the ResourceMappingDriverChain of Sylius: the entities of
 * the bundle are mapped as mapped superclasses (config/doctrine/), so that the application can extend them.
 *
 * - A class of the bundle that is the configured class (option "cleverage_ui_process.entities.<key>.class", the class
 *   of the bundle by default) is turned back into an entity; an overridden one stays a mapped superclass.
 * - The table of the class of the bundle is forced on the configured class of the application: a mapped superclass
 *   does not pass it on, and the table names are a contract of the bundle (shipped migrations). A table or a schema
 *   different from the bundle ones, a field or join column mapped differently (attribute or association override,
 *   in the overriding entity or in an intermediate mapped superclass), or an index named as one of the bundle,
 *   declared by the application, is rejected.
 * - An entity extending a class of the bundle without being configured is rejected with an explicit message.
 *
 * Done in the driver and not in a loadClassMetadata listener: the class metadata factory completes the id generator
 * (e.g. the name of the PostgreSQL sequence, from the table name) after the driver and before this event.
 *
 * @internal
 */
final readonly class OverridableEntitiesDriver implements MappingDriver
{
    /**
     * @var array<class-string, string> key of the "cleverage_ui_process.entities" option, by class of the bundle
     */
    private array $keys;

    /**
     * @param array<class-string, class-string> $classes the configured class, by class of the bundle
     */
    public function __construct(private MappingDriver $driver, private array $classes)
    {
        $keys = [];
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $keys[$entity['class']] = $key;
        }
        $this->keys = $keys;
    }

    public function loadMetadataForClass(string $className, PersistenceClassMetadata $metadata): void
    {
        if (!$metadata instanceof ClassMetadata) {
            $this->driver->loadMetadataForClass($className, $metadata);

            return;
        }

        // Before the driver: the default table name (from the naming strategy)
        $defaultTable = $metadata->table;

        $this->driver->loadMetadataForClass($className, $metadata);

        if (isset($this->classes[$className])) {
            if ($this->classes[$className] === $className) {
                $metadata->isMappedSuperclass = false;
            }

            return;
        }

        $bundleClass = $this->getBundleClass($className);
        if (null === $bundleClass || $metadata->isEmbeddedClass) {
            return;
        }
        if ($metadata->isMappedSuperclass) {
            // An intermediate mapped superclass of the application: its indexes would replace the ones of the bundle
            $this->checkIndexes($className, $bundleClass, $metadata);

            return;
        }
        $key = $this->keys[$bundleClass];
        if ($this->classes[$bundleClass] !== $className) {
            throw new MappingException(\sprintf('The entity "%s" extends "%s" of the CleverAge UiProcessBundle, which is not overridden by this class: set it in the "cleverage_ui_process.entities.%s.class" option (configured class: "%s").', $className, $bundleClass, $key, $this->classes[$bundleClass]));
        }

        $table = EntityClasses::ENTITIES[$key]['table'];
        if ($metadata->table['name'] !== $defaultTable['name'] && $metadata->table['name'] !== $table) {
            throw new MappingException(\sprintf('The entity "%s" overriding "%s" declares the table "%s": the table of an overriding entity is the one of the bundle, "%s".', $className, $bundleClass, $metadata->table['name'], $table));
        }
        if (isset($metadata->table['schema']) && ($defaultTable['schema'] ?? null) !== $metadata->table['schema']) {
            throw new MappingException(\sprintf('The entity "%s" overriding "%s" declares the schema "%s": the table of an overriding entity is the one of the bundle, "%s", without schema.', $className, $bundleClass, $metadata->table['schema'], $table));
        }
        $this->checkIndexes($className, $bundleClass, $metadata);

        // Compared with the mapping of the class of the bundle, not with the inherited one: an override may come from
        // an intermediate mapped superclass of the application. A change made to the class of the bundle by a
        // loadClassMetadata listener (inherited by the overriding entity) is rejected too: documented limitation
        $bundleMetadata = $this->loadBundleMetadata($bundleClass);
        foreach ($bundleMetadata->fieldMappings as $field => $mapping) {
            $inherited = $metadata->fieldMappings[$field] ?? null;
            if (null === $inherited || $this->normalize(get_object_vars($inherited)) != $this->normalize(get_object_vars($mapping))) {
                throw new MappingException(\sprintf('The entity "%s" overriding "%s" overrides the mapping of the "%s" field (column "%s"): the columns of the bundle cannot be overridden (nor changed by a loadClassMetadata listener of the application, which the overriding entity inherits).', $className, $bundleClass, $field, $mapping->columnName));
            }
        }
        // An association override may change the inverse side or the fetch mode, not the join columns
        $joinColumns = $this->getJoinColumns($metadata);
        foreach ($this->getJoinColumns($bundleMetadata) as $field => $bundleJoinColumns) {
            if (($joinColumns[$field] ?? null) != $bundleJoinColumns) {
                throw new MappingException(\sprintf('The entity "%s" overriding "%s" overrides the join columns of the "%s" association: the columns of the bundle cannot be overridden.', $className, $bundleClass, $field));
            }
        }
        $metadata->setPrimaryTable(['name' => $table]);
    }

    public function getAllClassNames(): array
    {
        return $this->driver->getAllClassNames();
    }

    public function isTransient(string $className): bool
    {
        return $this->driver->isTransient($className);
    }

    /**
     * The class of the bundle extended by the given class, if any.
     *
     * @return class-string|null
     */
    private function getBundleClass(string $className): ?string
    {
        foreach (array_keys($this->classes) as $bundleClass) {
            if (is_subclass_of($className, $bundleClass)) {
                return $bundleClass;
            }
        }

        return null;
    }

    /**
     * The indexes and unique constraints declared by the class (the inherited ones are added after the driver) must not
     * use a name of an index or unique constraint of the bundle: they would replace it, or collide with it.
     *
     * @param class-string          $bundleClass
     * @param ClassMetadata<object> $metadata
     */
    private function checkIndexes(string $className, string $bundleClass, ClassMetadata $metadata): void
    {
        $bundleTable = $this->loadBundleMetadata($bundleClass)->table;
        $bundleNames = [];
        foreach (['indexes', 'uniqueConstraints'] as $type) {
            foreach (array_keys($bundleTable[$type] ?? []) as $name) {
                if (\is_string($name)) {
                    $bundleNames[strtolower($name)] = $name;
                }
            }
        }
        foreach (['indexes', 'uniqueConstraints'] as $type) {
            foreach (array_keys($metadata->table[$type] ?? []) as $name) {
                if (\is_string($name) && isset($bundleNames[strtolower($name)])) {
                    throw new MappingException(\sprintf('The class "%s" extending "%s" declares the "%s" index, named as the "%s" index of the bundle: name your indexes differently.', $className, $bundleClass, $name, $bundleNames[strtolower($name)]));
                }
            }
        }
    }

    /**
     * The mapping of the class of the bundle alone (config/doctrine/), on new class metadata.
     *
     * @param class-string $bundleClass
     *
     * @return ClassMetadata<object>
     */
    private function loadBundleMetadata(string $bundleClass): ClassMetadata
    {
        $bundleMetadata = new ClassMetadata($bundleClass);
        $bundleMetadata->initializeReflection(new RuntimeReflectionService());
        $this->driver->loadMetadataForClass($bundleClass, $bundleMetadata);

        return $bundleMetadata;
    }

    /**
     * A mapping without the information of the class declaring or inheriting it.
     *
     * @param array<mixed> $mapping
     *
     * @return array<mixed>
     */
    private function normalize(array $mapping): array
    {
        unset($mapping['inherited'], $mapping['declared'], $mapping['originalClass'], $mapping['originalField'], $mapping['declaredField']);

        return $mapping;
    }

    /**
     * The join columns of each owning side to-one association, as arrays.
     *
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, list<array<mixed>>>
     */
    private function getJoinColumns(ClassMetadata $metadata): array
    {
        $joinColumns = [];
        foreach ($metadata->associationMappings as $field => $mapping) {
            if ($mapping instanceof ToOneOwningSideMapping) {
                $joinColumns[$field] = array_map(get_object_vars(...), $mapping->joinColumns);
            }
        }

        return $joinColumns;
    }
}

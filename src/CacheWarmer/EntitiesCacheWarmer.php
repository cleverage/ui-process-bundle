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

namespace CleverAge\UiProcessBundle\CacheWarmer;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

/**
 * Checks the mapping of the configured classes of the entities (option "cleverage_ui_process.entities") in each entity
 * manager mapping the entities of the bundle, so that an inconsistent configuration fails when the container is built
 * instead of during a process execution:
 *
 * - a configured class of the application must be mapped as an entity, along with the entities of the bundle;
 * - an entity extending a class of the bundle must be its configured class (see OverridableEntitiesDriver).
 *
 * Only the metadata drivers are used, never the class metadata factory: loading the metadata when the kernel boots
 * made the DoctrineMetadataCacheWarmer fail on cache:clear in prod (#262), and it may connect to the database.
 * Not optional: also run by the automatic rebuild of the container in debug mode.
 *
 * @internal
 */
final readonly class EntitiesCacheWarmer implements CacheWarmerInterface
{
    /**
     * @param array<class-string, class-string> $classes the configured class, by class of the bundle
     */
    public function __construct(
        private ManagerRegistry $registry,
        private array $classes,
    ) {
    }

    public function isOptional(): bool
    {
        return false;
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        $keys = [];
        foreach (EntityClasses::ENTITIES as $key => $entity) {
            $keys[$entity['class']] = $key;
        }

        foreach ($this->registry->getManagers() as $name => $manager) {
            if (!$manager instanceof EntityManagerInterface) {
                continue;
            }
            $driver = $manager->getConfiguration()->getMetadataDriverImpl();
            if (!$driver instanceof MappingDriver) {
                continue;
            }
            $mapped = array_filter(array_keys($this->classes), static fn (string $class): bool => !$driver->isTransient($class));
            if ([] === $mapped) {
                // A configured class of the application mapped without the class of the bundle loses the inherited fields
                foreach ($this->classes as $bundleClass => $class) {
                    if ($class !== $bundleClass && !$driver->isTransient($class)) {
                        throw new \LogicException(\sprintf('The "%s" entity manager maps the "%s" class of the "cleverage_ui_process.entities.%s.class" option, but not the entities of the CleverAge UiProcessBundle: map them in this entity manager too (config/doctrine/ of the bundle, "is_bundle: true" or "type: xml").', $name, $class, $keys[$bundleClass]));
                    }
                }

                continue;
            }
            $namingStrategy = $manager->getConfiguration()->getNamingStrategy();

            foreach ($mapped as $bundleClass) {
                $class = $this->classes[$bundleClass];
                if ($class !== $bundleClass && ($driver->isTransient($class) || !$this->isEntity($driver, $namingStrategy, $class))) {
                    throw new \LogicException(\sprintf('The "%s" class of the "cleverage_ui_process.entities.%s.class" option is not mapped as an entity by the "%s" entity manager, which maps the entities of the CleverAge UiProcessBundle: map it as an entity in this entity manager.', $class, $keys[$bundleClass], $name));
                }
            }

            // An entity extending a class of the bundle without being its configured class: rejected by the driver
            foreach ($driver->getAllClassNames() as $class) {
                foreach ($mapped as $bundleClass) {
                    if ($class !== $this->classes[$bundleClass] && is_subclass_of($class, $bundleClass)) {
                        $this->isEntity($driver, $namingStrategy, $class);
                    }
                }
            }
        }

        return [];
    }

    /**
     * @param class-string $class
     */
    private function isEntity(MappingDriver $driver, NamingStrategy $namingStrategy, string $class): bool
    {
        $metadata = $this->loadMetadata($driver, $namingStrategy, $class);

        return !$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass;
    }

    /**
     * Loads the mapping of the class with the (decorated) driver alone, on new class metadata given the fields and
     * associations of its mapped parent classes beforehand, as the class metadata factory does: the driver of the
     * bundle checks them, and the attribute and association overrides of the application need them.
     *
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function loadMetadata(MappingDriver $driver, NamingStrategy $namingStrategy, string $class): ClassMetadata
    {
        // The closest mapped parent class, skipping the transient ones, as the class metadata factory
        $parentClass = get_parent_class($class);
        while (false !== $parentClass && $driver->isTransient($parentClass)) {
            $parentClass = get_parent_class($parentClass);
        }
        $parent = false !== $parentClass ? $this->loadMetadata($driver, $namingStrategy, $parentClass) : null;

        $metadata = new ClassMetadata($class, $namingStrategy);
        $metadata->initializeReflection(new RuntimeReflectionService());
        if ($parent instanceof ClassMetadata) {
            foreach ($parent->fieldMappings as $mapping) {
                $mapping = clone $mapping;
                $this->addInheritanceInformation($mapping, $parent);
                $metadata->addInheritedFieldMapping($mapping);
            }
            foreach ($parent->associationMappings as $mapping) {
                $mapping = clone $mapping;
                $this->addInheritanceInformation($mapping, $parent);
                $metadata->addInheritedAssociationMapping($mapping);
            }
        }
        $driver->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $parent
     */
    private function addInheritanceInformation(AssociationMapping|FieldMapping $mapping, ClassMetadata $parent): void
    {
        if (!isset($mapping->inherited) && !$parent->isMappedSuperclass) {
            $mapping->inherited = $parent->name;
        }
        $mapping->declared ??= $parent->name;
    }
}

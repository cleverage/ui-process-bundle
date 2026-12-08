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

namespace CleverAge\UiProcessBundle\Doctrine\EventListener;

use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;

/**
 * An overridden class of the bundle stays a mapped superclass, which Doctrine still loads, queries and persists (e.g.
 * EntityManagerInterface::getRepository() or a DQL query with the class of the bundle) on the table of the overriding
 * entity, without any error: the wrong class would be used silently. Rejected when an instance of the exact class of
 * the bundle is persisted or loaded. Registered only when an entity is overridden.
 *
 * @internal
 */
final readonly class OverriddenEntityListener
{
    /**
     * @param array<class-string, class-string> $overridden the overriding class, by overridden class of the bundle
     */
    public function __construct(private array $overridden)
    {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->check($args->getObject());
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $this->check($args->getObject());
    }

    private function check(object $entity): void
    {
        $class = $entity::class;
        if (isset($this->overridden[$class])) {
            throw new \LogicException(\sprintf('The "%s" entity is overridden by "%s" (cleverage_ui_process.entities option): use the overriding class, or the interface of the entity resolved to it, instead of the class of the bundle.', $class, $this->overridden[$class]));
        }
    }
}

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

namespace CleverAge\UiProcessBundle\Doctrine;

use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\LogRecordInterface;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\ProcessScheduleInterface;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Entity\UserInterface;

/**
 * The classes of the entities of the bundle: the class of the bundle, or the class of the application overriding it
 * (option "cleverage_ui_process.entities.<key>.class").
 *
 * @internal
 */
final class EntityClasses
{
    /**
     * The entities of the bundle, by key of the "cleverage_ui_process.entities" option, with their interface and their
     * table. The table names are a contract of the bundle (shipped migrations, raw SQL of the purge-logs command): they
     * are forced on the overriding entities.
     *
     * @var array<string, array{class: class-string, interface: class-string, table: string}>
     */
    public const array ENTITIES = [
        'user' => ['class' => User::class, 'interface' => UserInterface::class, 'table' => 'process_user'],
        'process_execution' => ['class' => ProcessExecution::class, 'interface' => ProcessExecutionInterface::class, 'table' => 'process_execution'],
        'log_record' => ['class' => LogRecord::class, 'interface' => LogRecordInterface::class, 'table' => 'log_record'],
        'process_schedule' => ['class' => ProcessSchedule::class, 'interface' => ProcessScheduleInterface::class, 'table' => 'process_schedule'],
    ];

    /**
     * The configured classes of the current container, for the static getEntityFqcn() of the EasyAdmin CRUD
     * controllers (see register()).
     *
     * @var array<class-string, class-string>
     */
    private static array $current = [];

    /**
     * @param array<class-string, class-string> $classes the configured class, by class of the bundle
     */
    public function __construct(private readonly array $classes)
    {
    }

    /**
     * Makes the configured classes of this container the current ones: configurator of the EasyAdmin CRUD controllers
     * of the bundle (the controller given as argument is not used), called when one is created (EasyAdmin calls their
     * static getEntityFqcn() when the router cache is warmed up, before the bundle boots), and called when the bundle
     * boots (EasyAdmin also calls it on a class, e.g. for a menu item).
     */
    public function register(): void
    {
        self::$current = $this->classes;
    }

    /**
     * The configured class of the given class of the bundle, in the current container.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return class-string<T>
     */
    public static function current(string $class): string
    {
        /** @var class-string<T> $configured */
        $configured = self::$current[$class] ?? $class;

        return $configured;
    }

    /**
     * The configured class of the given class of the bundle.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return class-string<T>
     */
    public function get(string $class): string
    {
        /** @var class-string<T> $configured */
        $configured = $this->classes[$class] ?? $class;

        return $configured;
    }
}

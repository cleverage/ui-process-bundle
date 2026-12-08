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

namespace CleverAge\UiProcessBundle\Entity;

/**
 * The ProcessExecution entity, whatever its class: resolved to the configured class (option
 * "cleverage_ui_process.entities.process_execution.class") by the resolve_target_entities of Doctrine, in an association, a DQL
 * query or a repository (EntityManagerInterface::getRepository()).
 */
interface ProcessExecutionInterface
{
    public function getId(): ?int;

    public function getCode(): string;
}

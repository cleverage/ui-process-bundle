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

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;

/**
 * The User entity, whatever its class: resolved to the configured class (option
 * "cleverage_ui_process.entities.user.class") by the resolve_target_entities of Doctrine, in an association, a DQL
 * query or a repository (EntityManagerInterface::getRepository()).
 */
interface UserInterface extends SecurityUserInterface, PasswordAuthenticatedUserInterface
{
    public function getId(): ?int;

    public function getEmail(): ?string;
}

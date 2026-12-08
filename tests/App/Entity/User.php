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

namespace CleverAge\UiProcessBundle\Tests\App\Entity;

use CleverAge\UiProcessBundle\Entity\User as BaseUser;
use Doctrine\ORM\Mapping as ORM;

/**
 * Overrides the User entity of the bundle (option "cleverage_ui_process.entities.user.class"), with an additional
 * field. Mapped by the test kernels overriding the entities only (see TestKernel::OVERRIDE_ENTITIES).
 */
#[ORM\Entity]
class User extends BaseUser
{
    #[ORM\Column(nullable: true)]
    public ?string $department = null;
}

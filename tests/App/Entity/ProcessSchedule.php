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

use CleverAge\UiProcessBundle\Entity\ProcessSchedule as BaseProcessSchedule;
use Doctrine\ORM\Mapping as ORM;

/**
 * Overrides the ProcessSchedule entity of the bundle (option "cleverage_ui_process.entities.process_schedule.class"), with an additional
 * field. Mapped by the test kernels overriding the entities only (see TestKernel::OVERRIDE_ENTITIES).
 */
#[ORM\Entity]
class ProcessSchedule extends BaseProcessSchedule
{
    #[ORM\Column(nullable: true)]
    public ?string $comment = null;
}

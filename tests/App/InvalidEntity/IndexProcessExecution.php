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

namespace CleverAge\UiProcessBundle\Tests\App\InvalidEntity;

use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use Doctrine\ORM\Mapping as ORM;

/**
 * Overriding the ProcessExecution entity of the bundle: declares a unique constraint named as an index of the bundle,
 * in another case. Mapped by the unit tests only.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'IDX_PROCESS_EXECUTION_CODE', columns: ['start_date'])]
class IndexProcessExecution extends ProcessExecution
{
}

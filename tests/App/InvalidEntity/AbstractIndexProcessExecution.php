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
 * Intermediate mapped superclass of the application declaring an index named as one of the ProcessExecution entity of
 * the bundle (see IntermediateIndexProcessExecution). Mapped by the unit tests only.
 */
#[ORM\MappedSuperclass]
#[ORM\Index(name: 'idx_process_execution_code', columns: ['start_date'])]
abstract class AbstractIndexProcessExecution extends ProcessExecution
{
}

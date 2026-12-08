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

use Doctrine\ORM\Mapping as ORM;

/**
 * Overriding the ProcessExecution entity of the bundle through an intermediate mapped superclass overriding the mapping
 * of a column. Mapped by the unit tests only.
 */
#[ORM\Entity]
class IntermediateColumnProcessExecution extends AbstractColumnProcessExecution
{
}

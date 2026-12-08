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
 * Intermediate mapped superclass of the application overriding the mapping of a column of the ProcessExecution entity
 * of the bundle (see IntermediateColumnProcessExecution). Mapped by the unit tests only.
 */
#[ORM\MappedSuperclass]
#[ORM\AttributeOverrides([new ORM\AttributeOverride(name: 'code', column: new ORM\Column(name: 'code_renamed', length: 10))])]
abstract class AbstractColumnProcessExecution extends ProcessExecution
{
}

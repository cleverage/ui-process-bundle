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
 * Overriding the ProcessExecution entity of the bundle: Renames a column of the bundle. Mapped by the unit tests only.
 */
#[ORM\Entity]
#[ORM\AttributeOverrides([new ORM\AttributeOverride(name: 'code', column: new ORM\Column(name: 'process_code', length: 255))])]
class ColumnProcessExecution extends ProcessExecution
{
}

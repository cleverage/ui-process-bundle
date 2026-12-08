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

use CleverAge\UiProcessBundle\Entity\LogRecord;
use Doctrine\ORM\Mapping as ORM;

/**
 * Overriding the LogRecord entity of the bundle: overrides the join column of its association. Mapped by the unit tests
 * only.
 */
#[ORM\Entity]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'processExecution', joinColumns: [new ORM\JoinColumn(name: 'process_execution_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')])])]
class JoinColumnLogRecord extends LogRecord
{
}

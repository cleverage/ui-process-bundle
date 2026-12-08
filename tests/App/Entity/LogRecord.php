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

use Doctrine\ORM\Mapping as ORM;

/**
 * Overrides the LogRecord entity of the bundle (option "cleverage_ui_process.entities.log_record.class"), with an additional
 * field, and the association of the bundle made bidirectional (association override), through a class which is not
 * mapped. Mapped by the test kernels overriding the entities only (see TestKernel::OVERRIDE_ENTITIES).
 */
#[ORM\Entity]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'processExecution', inversedBy: 'logRecords')])]
class LogRecord extends AbstractLogRecord
{
    #[ORM\Column(nullable: true)]
    public ?string $host = null;
}

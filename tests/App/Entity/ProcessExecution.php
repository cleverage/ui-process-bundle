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

use CleverAge\UiProcessBundle\Entity\ProcessExecution as BaseProcessExecution;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Overrides the ProcessExecution entity of the bundle (option "cleverage_ui_process.entities.process_execution.class"), with an additional
 * field and the inverse side of the association of the log records (see the overriding LogRecord). Mapped by the test kernels overriding the entities only (see TestKernel::OVERRIDE_ENTITIES).
 */
#[ORM\Entity]
class ProcessExecution extends BaseProcessExecution
{
    #[ORM\Column(nullable: true)]
    public ?string $origin = null;

    /**
     * @var Collection<int, LogRecord>
     */
    #[ORM\OneToMany(targetEntity: LogRecord::class, mappedBy: 'processExecution')]
    public Collection $logRecords;

    /**
     * @param array<string|int, mixed>|null $context
     */
    public function __construct(string $code, string $logFilename, ?array $context = [])
    {
        parent::__construct($code, $logFilename, $context);
        $this->logRecords = new ArrayCollection();
    }
}

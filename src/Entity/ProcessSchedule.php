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

namespace CleverAge\UiProcessBundle\Entity;

use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Validator\CronExpression;
use CleverAge\UiProcessBundle\Validator\EveryExpression;
use CleverAge\UiProcessBundle\Validator\IsValidProcessCode;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mapped in config/doctrine/ProcessSchedule.orm.xml. Can be overridden by an entity of the application extending it (option
 * "cleverage_ui_process.entities.process_schedule.class"): see the "Override the entities" page of the reference.
 */
class ProcessSchedule implements ProcessScheduleInterface
{
    private ?int $id = null;

    #[IsValidProcessCode]
    private string $process;

    private ProcessScheduleType $type;
    #[Assert\When(
        expression: 'this.getType().value == "cron"', constraints: [new CronExpression()]
    )]
    #[Assert\When(
        expression: 'this.getType().value == "every"', constraints: [new EveryExpression()]
    )]
    private string $expression;

    private ?string $input = null;

    /**
     * @var string|array<string|int, mixed>
     */
    private string|array $context = [];

    private bool $enabled = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProcess(): ?string
    {
        // Not initialized for a new schedule
        return $this->process ?? null;
    }

    public function setProcess(string $process): static
    {
        $this->process = $process;

        return $this;
    }

    /**
     * @return array<string|int, mixed>
     */
    public function getContext(): array
    {
        if (\is_array($this->context)) {
            return $this->context;
        }
        /** @var array<string|int, mixed> $context */
        $context = json_decode($this->context, true);

        return $context;
    }

    /**
     * @param array<string|int, mixed> $context
     */
    public function setContext(array $context): void
    {
        $this->context = $context;
    }

    public function getNextExecution(): null
    {
        return null;
    }

    public function getType(): ProcessScheduleType
    {
        return $this->type;
    }

    public function setType(ProcessScheduleType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getExpression(): ?string
    {
        return $this->expression;
    }

    public function setExpression(string $expression): self
    {
        $this->expression = $expression;

        return $this;
    }

    public function getInput(): ?string
    {
        return $this->input;
    }

    public function setInput(?string $input): self
    {
        $this->input = $input;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }
}

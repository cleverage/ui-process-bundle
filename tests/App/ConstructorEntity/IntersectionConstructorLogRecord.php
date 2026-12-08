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

namespace CleverAge\UiProcessBundle\Tests\App\ConstructorEntity;

use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface;

/**
 * Accepts the constructor arguments of the LogRecord entity of the bundle with an intersection type. Not mapped: for the
 * check of the configured classes only.
 */
final class IntersectionConstructorLogRecord extends LogRecord
{
    public function __construct(object $record, ProcessExecutionInterface&\Stringable $processExecution)
    {
        \assert($record instanceof \Monolog\LogRecord && $processExecution instanceof ProcessExecution);
        parent::__construct($record, $processExecution);
    }
}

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
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution;

/**
 * Types the process execution with the overriding ProcessExecution entity of the application, the one the bundle
 * passes. Not mapped: for the check of the configured classes only.
 */
final class OverridingTypeConstructorLogRecord extends LogRecord
{
    public function __construct(\Monolog\LogRecord $record, ProcessExecution $processExecution)
    {
        parent::__construct($record, $processExecution);
    }
}

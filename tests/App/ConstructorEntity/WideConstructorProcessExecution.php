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

use CleverAge\UiProcessBundle\Entity\ProcessExecution;

/**
 * Accepts the constructor arguments of the ProcessExecution entity of the bundle with wider types. Not mapped: for the
 * check of the configured classes only.
 */
final class WideConstructorProcessExecution extends ProcessExecution
{
    /**
     * @param array<string|int, mixed>|null $context
     */
    public function __construct(string|\Stringable $code, mixed $logFilename, ?array $context = [])
    {
        parent::__construct((string) $code, \is_string($logFilename) ? $logFilename : 'file.log', $context);
    }
}

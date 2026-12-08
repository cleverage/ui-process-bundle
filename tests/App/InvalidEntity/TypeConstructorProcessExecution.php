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

/**
 * Changes the order of the constructor arguments of the ProcessExecution entity of the bundle, which creates its
 * instances.
 */
final class TypeConstructorProcessExecution extends ProcessExecution
{
    /**
     * @param array<string|int, mixed> $context
     */
    public function __construct(array $context, string $code = 'code', string $logFilename = 'file.log')
    {
        parent::__construct($code, $logFilename, $context);
    }
}

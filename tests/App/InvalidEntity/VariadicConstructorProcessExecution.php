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
 * Accepts the constructor arguments of the ProcessExecution entity of the bundle in a variadic parameter of the wrong
 * type (the context is an array).
 */
final class VariadicConstructorProcessExecution extends ProcessExecution
{
    public function __construct(string ...$arguments)
    {
        parent::__construct($arguments[0] ?? 'code', $arguments[1] ?? 'file.log');
    }
}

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
 * Cannot be instantiated by the bundle.
 */
abstract class AbstractProcessExecution extends ProcessExecution
{
}

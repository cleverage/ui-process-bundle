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

use CleverAge\UiProcessBundle\Entity\LogRecord as BaseLogRecord;

/**
 * An intermediate class of the application, not mapped, between the LogRecord entity of the bundle and the overriding
 * entity: the cache warmer skips it, as the class metadata factory.
 */
abstract class AbstractLogRecord extends BaseLogRecord
{
}

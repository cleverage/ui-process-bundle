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

use CleverAge\UiProcessBundle\Tests\App\OfflineEntityManager;

// The mapping of the entities for phpstan-doctrine (doctrine.objectManagerLoader of phpstan.neon): the entities of the
// bundle (config/doctrine/), not overridden
require __DIR__.'/../vendor/autoload.php';

return OfflineEntityManager::create(mapTestEntities: false, mapInvalidEntities: false);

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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return static function (ContainerConfigurator $container): void {
    $parameters = $container->parameters();
    $parameters->set('cleverage_ui_process.upload_directory', '%kernel.project_dir%/var/storage/uploads');
    // Delete the files sent as input of a process (launch form, HTTP API) once the process has been executed
    $parameters->set('cleverage_ui_process.delete_uploaded_files', true);
    // Days after which the files left in the upload directory are deleted by cleverage:ui-process:purge-uploaded-files, null to keep them
    $parameters->set('cleverage_ui_process.uploaded_files_max_days', null);
};

Upgrade Guide
=============

## v4.1

### AssetMapper

The schedule form reloads its context when the process changes (see the
[scheduler](docs/reference/05-scheduler.md)): its scripts are served by AssetMapper. `symfony/asset-mapper` is now
required by the bundle (installed by `composer update`), and the bundle prepends its `assets` directory to
`framework.asset_mapper.paths`, which also enables AssetMapper in the applications that did not use it.

* In production, compile the assets when deploying, otherwise the scripts of the bundle return a 404 and the context of
  a schedule is no longer reloaded when its process changes:

```bash
bin/console asset-map:compile
```

* The assets are served under the `/assets/` URL prefix (the default `framework.asset_mapper.public_prefix`).
* A schedule whose context has keys that the launch form of its process does not accept (`allow_extra_context: false`)
  displays a warning when it is edited: these keys are removed when it is saved.

## v4.0

### PHP, Symfony and ProcessBundle versions

PHP 8.2 and Symfony 6.4 are no longer supported: upgrade to PHP 8.3 or later, to Symfony 7.4 or 8.x and to
`cleverage/process-bundle` 6 (see its `UPGRADE.md`) before installing v4.0 (Composer keeps the bundle on v3
otherwise).

### Doctrine ORM 3

Doctrine ORM 2 is no longer supported: upgrade to Doctrine ORM 3.5 or later. The
`doctrine.orm.enable_lazy_ghost_objects` setting required with ORM 2 is no longer checked by the bundle.

`doctrine/persistence` 3 is no longer supported either: version 4.1 or later is required (the previous versions call
`spl_object_hash()`, deprecated by PHP 8.6).

### Root of the configuration

The root key of the configuration is renamed from `clever_age_ui_process` to `cleverage_ui_process`, like the other
`cleverage_*` names of the bundle (service ids, route names, container parameters) and the root of
`cleverage/process-bundle` 6 (`cleverage_process`). The former key is no longer recognized: `cache:clear` fails with
`There is no extension able to load the configuration for "clever_age_ui_process" (in "<file>")…`, including the one
run by Composer after `composer update` (v3 does not know the new key: rename it right after the update). Only the
configuration of the compiled environment is checked (a `when@prod` section fails on the production deployment only):
find every use of the former key (YAML files, including the `when@<env>` sections, PHP and XML configuration, kernel):

```bash
grep -rn 'clever_age_ui_process' config/ src/
```

and rename it to `cleverage_ui_process`: the YAML key (`cleverage_ui_process:`),
`$container->extension('cleverage_ui_process', [...])` in a PHP configuration, whose generated config builder
(Symfony 7.4) is `Symfony\Config\CleverageUiProcessConfig` (instead of `CleverAgeUiProcessConfig`), and the
`config:dump-reference` / `debug:config` commands (`config:dump-reference cleverage_ui_process`). The names of the
files created by the Flex recipe (`config/packages/clever_age_ui_process.yaml` and
`config/routes/clever_age_ui_process.yaml`) are free, you can rename them `cleverage_ui_process.yaml`; the key of the
routes import needs no change.

### Removal of the code deprecated in 3.x

The deprecations of 3.x are removed: fix the `Since cleverage/ui-process-bundle 3.x` notices of your logs before
upgrading.

#### Route names

The former route names, deprecated aliases since 3.3, are removed: generating a URL with one of them fails with
`Unable to generate a URL for the named route "process_list" as such route does not exist.`, and a `?routeName=<former
name>` URL of the dashboard (e.g. a bookmark) answers `404`. Use the `cleverage_ui_process_*` names (`path()` / `url()`,
`redirectToRoute()`, security configuration when `security.configure_firewall` is `false`...):

| Removed route name        | Route name                             |
|---------------------------|----------------------------------------|
| `process`                 | `cleverage_ui_process` (dashboard)     |
| `process_<crud>_<action>` | `cleverage_ui_process_<crud>_<action>` |
| `process_login`           | `cleverage_ui_process_login`           |
| `process_logout`          | `cleverage_ui_process_logout`          |
| `process_list`            | `cleverage_ui_process_list`            |
| `process_launch`          | `cleverage_ui_process_launch`          |
| `http_process_execute`    | `cleverage_ui_process_http_execute`    |

`config/routes/deprecated_aliases.yaml` is removed: if your application imports it explicitly, remove the import,
otherwise the routing fails to load (the routes imported with `@CleverAgeUiProcessBundle/config/routes/*.yaml` need no
change):

```yaml
# config/routes/clever_age_ui_process.yaml
# Remove
clever_age_ui_process_deprecated_aliases:
    resource: '@CleverAgeUiProcessBundle/config/routes/deprecated_aliases.yaml'
```

#### Upload directory parameter

The `upload_directory` container parameter, deprecated since 3.3, is removed: the bundle neither defines nor reads it.
If your application still sets it, the files uploaded from the launch form or the HTTP API are stored in the default
directory, `%kernel.project_dir%/var/storage/uploads`, instead, and the files already stored in the former directory
are no longer removed by `cleverage:ui-process:purge-uploaded-files`: set `cleverage_ui_process.upload_directory`.

```yaml
# config/services.yaml
parameters:
    # Before (ignored in 4.0)
    upload_directory: '%kernel.project_dir%/var/imports'
    # After
    cleverage_ui_process.upload_directory: '%kernel.project_dir%/var/imports'
```

#### Twig functions and filter

The former names of the Twig functions and filter, deprecated since 3.3, are removed: a template still using one of
them fails to compile (e.g. `Unknown "log_label" function.`). Update your templates (e.g. overridden templates of the
bundle):

| Removed name                     | Name                                                  |
|----------------------------------|-------------------------------------------------------|
| `log_label()`                    | `cleverage_ui_process_log_label()`                    |
| `log_translation()`              | `cleverage_ui_process_log_translation()`              |
| `log_css_class()`                | `cleverage_ui_process_log_css_class()`                |
| `get_last_execution_date()`      | `cleverage_ui_process_get_last_execution_date()`      |
| `get_process_source()`           | `cleverage_ui_process_get_process_source()`           |
| `get_process_target()`           | `cleverage_ui_process_get_process_target()`           |
| `resolve_ui_options()`           | `cleverage_ui_process_resolve_ui_options()`           |
| `md5` (filter)                   | `cleverage_ui_process_md5` (filter)                   |

#### `LogRecord::contextIsEmpty()`

`LogRecord::contextIsEmpty()`, deprecated since 3.1, is removed: use `hasContextInfo()`, which returns the same value
(`true` when the context is **not** empty).

#### UI options of the launch form

The `entrypoint_type`, `default` and `constraints` UI options, deprecated since 3.5, are removed (see the
[v3.5 section](#deprecated-ui-options-of-the-launch-form) for an example of migration):

| Removed option    | Replacement                                                                       |
|-------------------|-----------------------------------------------------------------------------------|
| `entrypoint_type` | `form.input.type` (`file`: `Symfony\Component\Form\Extension\Core\Type\FileType`) |
| `default.input`   | `form.input.default`                                                              |
| `default.context` | `form.context.<key>.default`                                                      |
| `constraints`     | `form.constraints` (same syntax)                                                  |

A process still using one of them fails with a dedicated `UndefinedOptionsException` naming its replacement, on
`cache:clear` / `cache:warmup` (optional cache warmer), on the process list, on the launch page and on the pages of the
process executions showing one of its executions (source and target columns):
`The "entrypoint_type" UI option of the process "app.import" was removed in 4.0: use "form.input.type" instead (see
UPGRADE.md).` Find them with:

```shell
grep -rnE '^\s*(entrypoint_type|default|constraints):' config/
```

and check the occurrences directly under `options.ui` only (`default` and `constraints` are also keys of
`form.input`, `form.context.<key>` and `form`).

A key of `default.context` that is not declared in `form.context` pre-filled a free context pair: declare it in
`form.context` with its `default` (it becomes a field of the launch form, `launch[context][<key>]`), or let the user add
it as a free pair.

The UI options returned by `ProcessConfigurationsManager::getUiOptions()` and by the
`cleverage_ui_process_resolve_ui_options()` Twig function no longer have the `entrypoint_type`, `default` and
`constraints` keys: `source`, `target`, `ui_launch_mode`, `run` and `form` (not resolved) only.

#### Process executions controller

The `$translator` argument of `ProcessExecutionCrudController::__construct()`, deprecated since 3.3, is removed: its
arguments are `$processExecutionRepository`, `$logDirectory` and `$staleAfter`. Only an application that redefines this
controller service is concerned: remove the `$translator` argument (`$staleAfter` is now the third positional one).

#### Final classes

`CleverAgeUiProcessBundle`, `ProcessExecutionManager`, `ProcessScheduleRepository`, `ProcessExecuteMessage` and
`ProcessExecutionNotification` are `final` (`@final since 3.3`): a class extending one of them fails with
`Class ... cannot extend final class ...`, and PHPUnit can no longer create a mock or a stub of them. Use the real
classes in your tests (e.g. a `ProcessScheduleRepository` on a test database, or a `ProcessExecutionManager` built with
its repository).

A `ProcessExecuteMessage` subclass of your application can no longer be declared: drain the queued messages of such a
subclass (`messenger:consume execute_process`, and the failure transport) before upgrading, they could not be
unserialized anymore. The messages of `ProcessExecuteMessage` itself queued by 3.x are still handled.

`ProcessExecutionRepository` is no longer marked `@final`: it was by mistake in 3.3 (its service is lazy, which needs a
class that is not final on PHP 8.3), it can be extended.

### CSRF protection of the login form and of the logout

The `form_login` and `logout` configurations of the `main` firewall configured by the bundle
(`security.configure_firewall`, enabled by default) now enable `enable_csrf`:

- login form: token id `authenticate`, parameter `_csrf_token`; the login template renders the `_csrf_token` field.
  If you override `@CleverAgeUiProcess/admin/login.html.twig` or submit the login form yourself, add the token:

  ```twig
  <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
  ```

- logout: token id `logout`, parameter `_csrf_token`; `/process/logout` without a valid token is refused (403). The
  logout link of the UI menu carries the token. If you link to the logout from your own templates, use `logout_path()`
  (or `logout_url()`) instead of `path('cleverage_ui_process_logout')`:

  ```twig
  <a href="{{ logout_path() }}">Logout</a>
  ```

The Symfony CSRF protection must be enabled (`framework.csrf_protection`, enabled by default when the session is),
otherwise the container fails to compile (`The logout of the "main" firewall is protected against CSRF…`): the UI
requires it in any case (the forms and actions of its pages use CSRF tokens). The bundle configuration is merged after
the application one, so `enable_csrf: false` in your `main` firewall is overridden: to keep the previous behaviour, set
`cleverage_ui_process.security.configure_firewall` to `false` and configure the firewall in your application, without
`enable_csrf` (see [configuring the security in your application](docs/reference/03-users_and_security.md#configuring-the-security-in-your-application)).

### API token generation

The "generateToken" action of the users (edit page) is now a POST form with a CSRF token per user and a confirmation:
the route `/process/user/{id}/generate-token` only accepts POST requests with a valid `csrfToken` query parameter
(`403` otherwise). Generate the API tokens from the button of the user edit page; the direct GET URL answers `405`.

### Mapping of the entities in XML

The entities of the bundle are now mapped in XML (`config/doctrine/` of the bundle) instead of attributes, so that they
can be overridden (see [override the entities](docs/reference/10-entities.md)). Nothing changes for an application
relying on `auto_mapping`, nor for the tables. An entity manager mapping the bundle explicitly with `type: attribute`
(e.g. the one of `process_execution.entity_manager`) must use `type: xml`, or omit `type` (detected from
`is_bundle: true`):

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        entity_managers:
            process_ui:
                mappings:
                    CleverAgeUiProcessBundle:
                        type: xml # Was: attribute
                        is_bundle: true
```

With `security.configure_firewall: false`, a user provider of your application on
`CleverAge\UiProcessBundle\Entity\User` keeps working, until the users are overridden (see [users &
security](docs/reference/03-users_and_security.md)): use `CleverAge\UiProcessBundle\Entity\UserInterface`, as the
bundle does.

### `BIGINT` id of the log records

The migration `Version20261207120000` changes `log_record.id` from `INT` to `BIGINT` (and the sequence of the column on
PostgreSQL). It rewrites the whole `log_record` table and its indexes, which are locked meanwhile (the processes writing
their logs wait for it, and on PostgreSQL the logs list of the UI too), and needs about their size in free disk space.
On a large table, purge the old log records first (`cleverage:ui-process:purge-logs`, see
[log retention](docs/reference/04-process_executions_and_logs.md#log-retention)) and run the migration while no process
runs (workers, scheduler and cron jobs stopped).

Reverting it (`doctrine:migrations:migrate prev`) fails once an id over 2 147 483 647 has been generated (MySQL without
a strict SQL mode truncates such ids instead). On MySQL and MariaDB, once those log records are purged, it succeeds but
every following log record insert fails: the auto-increment counter stays over the maximum of an `INT`.

## v3.5

### Deprecated UI options of the launch form

The `entrypoint_type`, `default` and `constraints` UI options are deprecated in favor of the new `form` option (see
[process UI options](docs/reference/02-process_ui_options.md#form-fields)), and will be removed in 4.0:

| Deprecated option   | Replacement                                                                       |
|---------------------|-----------------------------------------------------------------------------------|
| `entrypoint_type`   | `form.input.type`                                                                 |
| `default.input`     | `form.input.default`                                                              |
| `default.context`   | `form.context.<key>.default` (or a free pair with `form.allow_extra_context`)     |
| `constraints`       | `form.constraints`                                                                |

```yaml
# Before
options:
    ui:
        ui_launch_mode: form
        entrypoint_type: file
        default:
            context:
                - key: delimiter
                  value: ','
        constraints:
            - Collection:
                  fields:
                      input:
                          - File: { extensions: [csv] }
                      context:
                          - Collection:
                                fields:
                                    delimiter:
                                        - Choice: { choices: [',', ';'] }

# After
options:
    ui:
        ui_launch_mode: form
        form:
            input:
                type: Symfony\Component\Form\Extension\Core\Type\FileType
                options:
                    constraints:
                        - File:
                              # A CSV file is often detected as "text/plain" (semicolon delimiter, few lines): allow it explicitly
                              extensions:
                                  csv: ['text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'text/x-comma-separated-values']
            context:
                delimiter:
                    type: Symfony\Component\Form\Extension\Core\Type\ChoiceType
                    default: ','
                    options:
                        choices: { 'Comma (,)': ',', 'Semicolon (;)': ';' }
                        required: true
```

- Mixing a deprecated option and its replacement (e.g. `entrypoint_type` and `form.input`, or `constraints` and
  `form.constraints`) raises an `InvalidOptionsException`.
- The HTML names of the free context pairs of the launch form change from `launch[context][<index>][key|value]` to
  `launch[context][extra][<index>][key|value]`: update the functional tests of your application that submit this
  form.
- The `context` child of `LaunchType` is now a compound `FormType` (the declared fields, then the `extra`
  `CollectionType` of the free pairs) instead of a `CollectionType`: update the form theme blocks of your application
  (`_launch_context_entry_*` becomes `_launch_context_extra_entry_*`), the form type extensions and the code using
  `$form->get('context')`.
- The duplicated keys of `default.context` are merged, the last pair wins (two pairs were displayed).
- A process using a deprecated option triggers its deprecations each time its launch form is displayed: expect them
  in the deprecation logs until the process is migrated.

## v3.4.1

### Processes stopped by a `stop` task

A process stopped on purpose by a `stop` task with log levels counted in its report (`logs.report_increment_level`) is
notified as `finish_with_report` (notified by default) instead of `stopped`. If you added `stopped` to the notified
`statuses` after upgrading to 3.4, you can remove it: only the stops without such log levels are left.

## v3.4

No deprecation in this version (the `$translator` argument of `ProcessExecutionCrudController::__construct()` triggers
its notice since this version, see v3.3).

### Login throttling

The `main` firewall configured by the bundle (`security.configure_firewall`, enabled by default) limits the login
attempts (Symfony `login_throttling`: 5 failed attempts per minute for a username and an IP address, 25 for an IP
address). `symfony/rate-limiter` is now required. The settings can be changed in the `main` firewall of your
application:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            login_throttling:
                max_attempts: 3
```

### Uploaded files

The files sent as input of a process (launch form, HTTP API) are deleted from the upload directory once the process
has been executed, successfully or not (they were kept forever). To keep them, e.g. when a process stores the path of
its input:

```yaml
# config/services.yaml
parameters:
    cleverage_ui_process.delete_uploaded_files: false
```

### Process bundle 5.5

`cleverage/process-bundle` `^5.5` is required: follow its
[upgrade guide](https://github.com/cleverage/process-bundle/blob/main/UPGRADE.md#v55).

### Processes stopped by a `stop` task

A process stopped on purpose by a `stop` task is recorded with the `stopped` status (it was `finish`), and notified as
`stopped`: the `stopped` executions are not notified by default, add `stopped` to the notified `statuses` to keep a
notification.

## v3.3

### Route names

The routes of the bundle are prefixed with `cleverage_ui_process_`. The former names are deprecated aliases, removed in
4.0: update the references in your application (`path()` / `url()`, `redirectToRoute()`, security configuration when
`security.configure_firewall` is `false`...).

| Before (deprecated)       | After                                  |
|---------------------------|----------------------------------------|
| `process`                 | `cleverage_ui_process` (dashboard)     |
| `process_<crud>_<action>` | `cleverage_ui_process_<crud>_<action>` |
| `process_login`           | `cleverage_ui_process_login`           |
| `process_logout`          | `cleverage_ui_process_logout`          |
| `process_list`            | `cleverage_ui_process_list`            |
| `process_launch`          | `cleverage_ui_process_launch`          |
| `http_process_execute`    | `cleverage_ui_process_http_execute`    |

The routes of the CRUD pages are generated by EasyAdmin from the dashboard route name, e.g.
`process_process_execution_index` is now `cleverage_ui_process_process_execution_index`.

### Upload directory parameter

The `upload_directory` container parameter is deprecated, use `cleverage_ui_process.upload_directory`: it will be
removed in 4.0. Setting `upload_directory` in your application still works (with a deprecation), unless
`cleverage_ui_process.upload_directory` is also set.

```yaml
# config/services.yaml
parameters:
    # Before (deprecated)
    upload_directory: '%kernel.project_dir%/var/imports'
    # After
    cleverage_ui_process.upload_directory: '%kernel.project_dir%/var/imports'
```

### Twig functions and filter

The Twig functions and filter of the bundle are prefixed with `cleverage_ui_process_`. The former names are deprecated,
removed in 4.0: update your templates (e.g. overridden templates of the bundle).

| Before (deprecated)              | After                                                 |
|----------------------------------|-------------------------------------------------------|
| `log_label()`                    | `cleverage_ui_process_log_label()`                    |
| `log_translation()`              | `cleverage_ui_process_log_translation()`              |
| `log_css_class()`                | `cleverage_ui_process_log_css_class()`                |
| `get_last_execution_date()`      | `cleverage_ui_process_get_last_execution_date()`      |
| `get_process_source()`           | `cleverage_ui_process_get_process_source()`           |
| `get_process_target()`           | `cleverage_ui_process_get_process_target()`           |
| `resolve_ui_options()`           | `cleverage_ui_process_resolve_ui_options()`           |
| `md5` (filter)                   | `cleverage_ui_process_md5` (filter)                   |

### Process executions controller

The `$translator` argument of `ProcessExecutionCrudController::__construct()` is deprecated (it is not used since 3.3,
the duration format being defined in the `admin/field/duration.html.twig` template): passing it triggers a deprecation,
it will be removed in 4.0. Only an application that redefines this controller service is concerned.

### Process bundle 5.4

`cleverage/process-bundle` `^5.4` is required: follow its
[upgrade guide](https://github.com/cleverage/process-bundle/blob/main/UPGRADE.md#v54).

### Doctrine ORM 2

With Doctrine ORM 2, the container compilation fails unless lazy ghost objects are enabled (the legacy proxies cannot
handle the readonly properties of the entities). Nothing changes with ORM 3.

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        enable_lazy_ghost_objects: true
```

### Final classes

`ProcessExecutionManager`, `ProcessExecutionRepository`, `ProcessScheduleRepository`, `ProcessExecuteMessage`,
`ProcessExecutionNotification` and `CleverAgeUiProcessBundle` are marked `@final`, they will be `final` in 4.0
(extending them triggers a deprecation with the Symfony `DebugClassLoader`). The entities stay open. The infrastructure
classes (extension, configuration, commands, controllers, EasyAdmin fields and filters, form types, Messenger and
Monolog handlers, Twig extensions...) are `@internal`.

## v3.1

### Log record context

`LogRecord::contextIsEmpty()` is deprecated (misnamed: it returns `true` when the context is not empty), use
`hasContextInfo()`. The notice is triggered since 3.3.

## v3.0

### PHP, Symfony and ProcessBundle versions

PHP 8.1 and Symfony 7.3 are no longer supported: upgrade to PHP 8.2 or later, to Symfony 6.4, 7.4 or 8.x and to
`cleverage/process-bundle` 5 (see its `UPGRADE.md`) before installing v3.0 (Composer keeps the bundle on v2
otherwise). Doctrine DBAL 3.10 or 4.4+, ORM 2.20 or 3.5+, DoctrineBundle 2.18 or 3.1+, DoctrineMigrationsBundle 3.7+
and EasyAdmin 5 (below) are required.

### Import routes

```yaml
// Before (2.x)
ui-process-bundle:
  resource: '@CleverAgeUiProcessBundle/src/Controller'
  type: attribute

// After (3.x)
ui-process-bundle:
  resource: '@CleverAgeUiProcessBundle/config/routes/*.yaml'
```
### EasyAdmin

If you have specific EasyAdmin code on your project, please follow the official [Upgrade Guide](https://github.com/EasyCorp/EasyAdminBundle/blob/5.x/UPGRADE.md)

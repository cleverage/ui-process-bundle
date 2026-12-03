Upgrade Guide
=============

## v4.0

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

The Symfony CSRF protection must be enabled (`framework.csrf_protection`, enabled by default when the session is). The
bundle configuration is merged after the application one, so `enable_csrf: false` in your `main` firewall is
overridden: to keep the previous behaviour, set `clever_age_ui_process.security.configure_firewall` to `false` and configure
the firewall in your application (see [configuring the security in your application](docs/reference/03-users_and_security.md#configuring-the-security-in-your-application)).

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

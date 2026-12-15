Bundle configuration
====================

YAML Configuration
------------------

Every key is optional. Default values are shown below (also displayed, with the description of each option, by
`bin/console config:dump-reference cleverage_ui_process`; `bin/console debug:config cleverage_ui_process` shows the
current configuration).

```yaml
# config/packages/cleverage_ui_process.yaml
cleverage_ui_process:
    security:
        roles: ['ROLE_ADMIN']
        permissions: []
        configure_firewall: true
    logs:
        store_in_database: true
        database_level: ~ # Debug when kernel.environment is "dev", else Info
        file_level: ~ # Debug when kernel.environment is "dev", else Info
        report_increment_level: Warning
        database_max_days: ~
        file_max_days: ~
    design:
        logo_path: 'bundles/cleverageuiprocess/logo.jpg'
    notification:
        enabled: false
        statuses: [failed, finish_with_report]
        channels: []
        recipients: []
    process_execution:
        heartbeat_interval: 5
        stale_after: 900
        entity_manager: ~
    entities:
        user:
            class: CleverAge\UiProcessBundle\Entity\User
        process_execution:
            class: CleverAge\UiProcessBundle\Entity\ProcessExecution
        log_record:
            class: CleverAge\UiProcessBundle\Entity\LogRecord
        process_schedule:
            class: CleverAge\UiProcessBundle\Entity\ProcessSchedule
```

Options
-------

### security

| Key     | Type       | Default          | Description                                                                                                                                       |
|---------|------------|------------------|---------------------------------------------------------------------------------------------------------------------------------------------------|
| `roles` | `string[]` | `['ROLE_ADMIN']` | Roles that can be assigned to a user in the UI user edit form. `ROLE_USER` is always granted to every user (see [users & security](03-users_and_security.md)). |
| `permissions` | `list`  | `[]`             | Permissions on the processes: rules giving, by process code or pattern (`processes`, required, at least one non-empty code or pattern), the roles granted to view, execute and schedule the processes (`view`, `execute`, `schedule`, optional) (see [permissions on the processes](03-users_and_security.md#permissions-on-the-processes)). Without rule, every user is granted everything. |
| `configure_firewall` | `bool` | `true` | Add the `process_user_provider` user provider and configure the `main` firewall of the application (overriding its provider, login form and logout). `false`: no `security` configuration is added, configure it in your application (see [users & security](03-users_and_security.md#configuring-the-security-in-your-application)). Must be a literal boolean (no parameter nor environment variable). |

### logs

See [process executions & logs](04-process_executions_and_logs.md) for the whole logging mechanism.

| Key                      | Type     | Default                                   | Description                                                                                                                                  |
|--------------------------|----------|-------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------|
| `store_in_database`      | `bool`   | `true`                                    | Enable/disable the storage of process logs in database (`log_record` table). The log file is always written.                               |
| `database_level`         | `string`, `int`, `null` | `Debug` on `dev` environment, else `Info` | Minimum Monolog level of the log records stored in database. `null`: the default.                                                            |
| `file_level`             | `string`, `int`, `null` | `Debug` on `dev` environment, else `Info` | Minimum Monolog level of the log records written in the execution log file. `null`: the default.                                             |
| `report_increment_level` | `string` | `Warning`                                 | Minimum Monolog level from which a log record increments the execution report (one counter per level, e.g. `Warning: 3`, `Error: 1`). Only records passing `file_level` are counted. These records are also inserted in database right away, below `Error` at most every `process_execution.heartbeat_interval` seconds (see [database logs](04-process_executions_and_logs.md#database-logs)). |
| `database_max_days`      | `int`, `null` | `null`                               | Days after which the log records are deleted from database by the [`cleverage:ui-process:purge-logs`](07-console_commands.md#cleverageui-processpurge-logs) command. `null`: kept. Can be overridden by process. |
| `file_max_days`          | `int`, `null` | `null`                               | Days after which the log files are deleted by the [`cleverage:ui-process:purge-logs`](07-console_commands.md#cleverageui-processpurge-logs) command. `null`: kept. Can be overridden by process. |

See [log retention](04-process_executions_and_logs.md#log-retention).

Levels are Monolog level names (case-insensitive): `Debug`, `Info`, `Notice`, `Warning`, `Error`, `Critical`,
`Alert`, `Emergency`; `database_level` and `file_level` also accept the level values (`100` to `600`). An invalid level
fails when the container is compiled (`Invalid configuration for path "cleverage_ui_process.logs.<key>"`). A level
given by an environment variable is only checked at runtime, by Monolog.

### design

| Key         | Type     | Default                                 | Description                                                                                                |
|-------------|----------|-----------------------------------------|------------------------------------------------------------------------------------------------------------|
| `logo_path` | `string` | `bundles/cleverageuiprocess/logo.jpg`   | Path, relative to the public directory, of the logo displayed in the UI navigation. The default logo requires `bin/console assets:install`. |

### notification

Notification of the end of the process executions, with [symfony/notifier](https://symfony.com/doc/current/notifier.html)
(optional dependency). Each key can be overridden by process. See [notifications](09-notifications.md).

| Key          | Type       | Default                          | Description                                                                                                                         |
|--------------|------------|----------------------------------|-------------------------------------------------------------------------------------------------------------------------------------|
| `enabled`    | `bool`     | `false`                          | Notify the end of the process executions. `true` requires `symfony/notifier`.                                                       |
| `statuses`   | `string[]` | `[failed, finish_with_report]`   | Ends of process executions to notify: `failed`, `finish_with_report` (finished, or stopped by a `StopTask`, with log levels counted in its report), `finish` (finished without them), `stopped` (stopped from the UI, or by a `StopTask` without them). |
| `channels`   | `string[]` | `[]`                             | Notifier channels, e.g. `chat/slack`, `email`. Empty: the `channel_policy` of the notifier, by importance.                           |
| `recipients` | `array[]`  | `[]`                             | Recipients, with an `email` and/or a `phone`. Empty: the `admin_recipients` of the notifier.                                         |

### process_execution

See [stopping a process execution](04-process_executions_and_logs.md#stopping-a-process-execution) and
[not responding executions](04-process_executions_and_logs.md#not-responding-executions).

| Key                  | Type  | Default | Description                                                                                                                                          |
|----------------------|-------|---------|------------------------------------------------------------------------------------------------------------------------------------------------------|
| `heartbeat_interval` | `int` | `5`     | Seconds between two updates of the heartbeat of a running process execution, which also read its stop request (minimum `1`). Also the minimum interval between two insertions right away of the log records counted in the report, below `Error` (see [database logs](04-process_executions_and_logs.md#database-logs)).                     |
| `stale_after`        | `int` | `900`   | Seconds without heartbeat after which a started process execution is displayed as not responding, and can be marked as failed (minimum `1`). Keep it above the longest task call of your processes. |
| `entity_manager`     | `?string` | `null` | Name of the Doctrine entity manager writing the process executions, their logs and their heartbeat (`null`: the default one, shared with the process tasks). See [entity manager of the process executions](04-process_executions_and_logs.md#entity-manager-of-the-process-executions). |

### entities

Class of each entity: the class of the bundle, or an entity of your application extending it, which keeps its table.
See [override the entities](10-entities.md).

| Key                       | Type     | Default                                             |
|---------------------------|----------|-----------------------------------------------------|
| `user.class`              | `string` | `CleverAge\UiProcessBundle\Entity\User`             |
| `process_execution.class` | `string` | `CleverAge\UiProcessBundle\Entity\ProcessExecution` |
| `log_record.class`        | `string` | `CleverAge\UiProcessBundle\Entity\LogRecord`        |
| `process_schedule.class`  | `string` | `CleverAge\UiProcessBundle\Entity\ProcessSchedule`  |

Container parameters
--------------------

| Parameter                               | Default                                   | Description |
|-----------------------------------------|-------------------------------------------|-------------|
| `cleverage_ui_process.upload_directory` | `%kernel.project_dir%/var/storage/uploads` | Directory where files uploaded from the launch form or the [HTTP API](06-http_api.md) are stored before being passed as process input. |
| `cleverage_ui_process.delete_uploaded_files` | `true` | Delete the uploaded file once the process has been executed (successfully or not), by the Messenger handler or by the HTTP API when the process is not queued; the file of a request rejected by the HTTP API is also deleted. Only the files written by the bundle for the execution are deleted, never a file given by its path, even in `cleverage_ui_process.upload_directory`. A message failing in a Messenger worker keeps its file while it will be retried, or when it is sent to a failure transport (see [messenger](08-messenger.md#uploaded-files)). Set it to `false` to keep them, e.g. when a process stores the path of its input. |
| `cleverage_ui_process.uploaded_files_max_days` | `null` | Days after which the files left in `cleverage_ui_process.upload_directory` (written by the launch form or the HTTP API, and not deleted after the execution) are deleted by the [`cleverage:ui-process:purge-uploaded-files`](07-console_commands.md#cleverageui-processpurge-uploaded-files) command, `null` to keep them. At least `1`. |

It can be overridden in your application:

```yaml
# config/services.yaml
parameters:
    cleverage_ui_process.upload_directory: '%kernel.project_dir%/var/imports'
```

Configuration added to other bundles
------------------------------------

The bundle configures other bundles, so that it works out of the box. The Messenger configuration is prepended: your
application configuration overrides it. The other ones are added after your application configuration, so they override
it. Each one is skipped when the bundle is not enabled. The Doctrine services are changed by a compiler pass, along
with yours (`resolve_target_entities` of your application included).

| Bundle               | Configuration                                                                                                                                                                                   |
|----------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `monolog`            | `pb_ui_file` and `pb_ui_orm` handlers (with their `*_filter` handlers) listening to the `cleverage_process` and `cleverage_process_task` channels. See [process executions & logs](04-process_executions_and_logs.md). |
| `doctrine_migrations` | Migrations path `CleverAge\UiProcessBundle\Migrations`.                                                                                                                                        |
| `framework`          | Messenger `execute_process` transport (`doctrine://default`, no retry) and routing of `ProcessExecuteMessage` to it. See [messenger](08-messenger.md).                                            |
| `security`           | `process_user_provider` user provider (of `CleverAge\UiProcessBundle\Entity\UserInterface`, resolved to the configured class of the users) and the `main` firewall, unless `security.configure_firewall` is `false`. See [users & security](03-users_and_security.md). |
| `doctrine`           | The interfaces of the entities resolved to their configured classes (`resolve_target_entities`, for all the entity managers), and the metadata driver of each entity manager decorated to map the entities of the bundle. See [override the entities](10-entities.md). |

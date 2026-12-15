Latest
------

## Changes
* [#314](https://github.com/cleverage/ui-process-bundle/issues/314) Scheduler: the context of a schedule is entered with the fields of the launch form of its process (`ui.form.context`: types, default values, field constraints), instead of free key/value pairs only (still available when the process allows extra context, or declares no launch form); the `ui.form.constraints` of the process are validated when the schedule is saved, on the input of the schedule and its typed context. The new internal `ContextFormType` is shared with the launch form. When the process is changed in the schedule form, only the context row is reloaded, with [htmx](https://htmx.org) 2.0.11 (served from the `public/` directory of the bundle, as its logo: `assets:install`, see `UPGRADE.md`). The context is still stored as a list of `key`/`value` rows: the stored values are read back into the format of their field (enum cases, dates, durations), a value that its field cannot read is displayed empty, and a warning names the stored keys that are not displayed (removed when the schedule is saved). The launch form of a private process is never displayed, invalid UI options or launch form fall back to free key/value pairs with a warning. The `execution_user` context key is reserved in a schedule (it is only set when a process is launched from the UI), and removed from the context of the scheduled runs (`CronProcessMessageHandler`). Update documentation, add tests.
* [#336](https://github.com/cleverage/ui-process-bundle/issues/336) Permissions on the processes: the new `security.permissions` rules give, by process code or pattern (`*`), the roles granted to view a process (list, executions, logs), to execute it (UI launch, HTTP API, stop and mark as failed of its executions) and to schedule it (which also requires the roles to execute it), checked by the new `ProcessVoter` (`PROCESS_VIEW`, `PROCESS_EXECUTE` and `PROCESS_SCHEDULE` attributes, on a process code, an execution, a log record or a schedule, public API for the voters of the application; through the access decision manager, the role hierarchy of the application applies). Without rule, every user is granted everything, as before; `ROLE_ADMIN` is always granted everything. The executions, logs and schedules of the processes not granted are neither listed nor counted, their detail, log file, stop, mark as failed, edition and deletion answer `403`, as the launch page and the HTTP API (the uploaded file is deleted); the launch and executions actions of the process list are only displayed to the users granted. Supersedes the proof of concept #39. Update documentation, add tests.

## Fixes
* [#315](https://github.com/cleverage/ui-process-bundle/issues/315) Log file of the process executions run by a long-running process (Messenger worker): with Monolog 3.10 or later, one execution out of two had no log file (its logs were only stored in the database), the `StreamHandler` closing the stream itself at the first record of the next execution forgot its file (and with Monolog 3.8 or later, after a failed write); a record written again after such a closing is counted once in the report. The internal `ProcessHandler::resetFilename()` ends an execution, `close()` only closes the stream, `reset()` (between two jobs) forgets the file. Add tests.

v4.0
------

## BC breaks
* [#211](https://github.com/cleverage/ui-process-bundle/issues/211) Remove the code deprecated in 3.x: the former route names (`config/routes/deprecated_aliases.yaml`, `DeprecatedEasyAdminRouteAliasLoader`), the `upload_directory` parameter (`UploadDirectoryParameterPass`), the Twig functions and filter without the `cleverage_ui_process_` prefix, `LogRecord::contextIsEmpty()`, the `$translator` argument of `ProcessExecutionCrudController` and the `entrypoint_type`, `default` and `constraints` UI options (a process still using one of them fails with a message naming its replacement) are removed; `CleverAgeUiProcessBundle`, `ProcessExecutionManager`, `ProcessScheduleRepository`, `ProcessExecuteMessage` and `ProcessExecutionNotification` are `final`, `ProcessExecutionRepository` is no longer marked `@final` (by mistake in 3.3, its service is lazy) (see `UPGRADE.md`). Update documentation and tests.
* [#313](https://github.com/cleverage/ui-process-bundle/issues/313) Drop the support of PHP 8.2 and Symfony 6.4: PHP 8.3 or later, Symfony 7.4 or 8.x and `cleverage/process-bundle` 6 are required, `symfony/polyfill-php83` is no longer required; Doctrine ORM 3.5 or later is required, ORM 2 is no longer supported (see `UPGRADE.md`). Update documentation.
* [#320](https://github.com/cleverage/ui-process-bundle/issues/320) `doctrine/persistence` 4.1 or later is required, version 3 is no longer supported (see `UPGRADE.md`): the previous versions call `spl_object_hash()`, deprecated by PHP 8.6.
* [#321](https://github.com/cleverage/ui-process-bundle/issues/321) The root of the configuration is renamed from `clever_age_ui_process` to `cleverage_ui_process` (alias of the extension), the former one is no longer recognized (see `UPGRADE.md`). Update documentation and tests.
* [#93](https://github.com/cleverage/ui-process-bundle/issues/93) Protect the login form and the logout against CSRF: `enable_csrf` on the `form_login` and `logout` configurations of the firewall configured by the bundle, `csrf_token_intention` passed to the login template when the CSRF protection is enabled, `symfony/security-csrf` required (it was only a dev dependency); the container fails to compile with a message explaining how to fix it when the CSRF protection of the framework is disabled (`CsrfProtectionPass`) (see `UPGRADE.md`). Update documentation and add tests.
* [#115](https://github.com/cleverage/ui-process-bundle/issues/115) Users: the "generateToken" action is a POST form with a CSRF token per user and a confirmation (it was a link: a simple GET request replaced the API token), its route only accepts POST requests (a GET request answers `405`); the token is generated with `random_bytes()` (see `UPGRADE.md`). Add tests.
* [#294](https://github.com/cleverage/ui-process-bundle/issues/294) `log_record.id` is a `BIGINT` (mapping and migration `Version20261207120000`, which also changes the sequence of the column on PostgreSQL): the maximum of an `INT`, 2 147 483 647, is reached in about 7 months by an application writing 10 million log records a day, and the ids are not reused after a purge. The migration rewrites the `log_record` table (see `UPGRADE.md`). Update documentation.
* [#37](https://github.com/cleverage/ui-process-bundle/issues/37) Allow overriding the entities: an entity of the application extending `User`, `ProcessExecution`, `LogRecord` or `ProcessSchedule` replaces it (new `entities.<user|process_execution|log_record|process_schedule>.class` options), on the table of the bundle (only its fields add columns). The entities are mapped in XML as mapped superclasses (`config/doctrine/`, instead of attributes), turned back into entities when not overridden by the new internal `OverridableEntitiesDriver`, decorating the metadata driver of each entity manager (it forces the table of the bundle on the overriding entity, and rejects another table or schema, an attribute override, an association override of the join columns, or an index named as one of the bundle); the new interfaces `UserInterface`, `ProcessExecutionInterface`, `LogRecordInterface` and `ProcessScheduleInterface` are resolved to the configured classes (`resolve_target_entities`, `LogRecord::$processExecution` targets `ProcessExecutionInterface`), the `process_user_provider` user provider reads `UserInterface`. An overridden class of the bundle is rejected when persisted or loaded (internal `OverriddenEntityListener`); the configured classes are checked when the container is compiled (they must extend the class of the bundle, and accept its constructor arguments) and when the cache is warmed up (internal `EntitiesCacheWarmer`: mapped as entities along with the entities of the bundle, no unconfigured subclass). An entity manager mapping the bundle with `type: attribute` must use `type: xml` (see `UPGRADE.md`). Add documentation ("Override the entities") and tests, the CI checks the schema of overriding entities on MySQL, MariaDB and PostgreSQL.

## Changes
* [#313](https://github.com/cleverage/ui-process-bundle/issues/313) Tests on PHPUnit 12.5 and 13 (PHPUnit 10 and 11 dropped), with the lowest dependencies on PHP 8.3 and 8.5.
* [#320](https://github.com/cleverage/ui-process-bundle/issues/320) Support PHP 8.6: tests on PHP 8.6 (lowest dependencies, highest with Symfony 7.4 and 8.x), PHPStan and Rector on PHP 8.6, `symfony/polyfill-php86` is required so that the PHP 8.6 functions can be used on PHP 8.3 to 8.5. `symfony/form` 7.4.17 or 8.1.5 and `doctrine/doctrine-bundle` 2.19.2 or 3.3.3 or later are required: the previous versions call `spl_object_hash()`, deprecated by PHP 8.6.
* [#317](https://github.com/cleverage/ui-process-bundle/issues/317) Documentation: the root of the configuration of `cleverage/process-bundle` 6 is `cleverage_process` (cleverage/process-bundle#111), in the documentation and the bug report template.
* [#319](https://github.com/cleverage/ui-process-bundle/issues/319) Documentation: the scheduled process cookbook uses the `class` option of the `doctrine_reader` task of `cleverage/doctrine-process-bundle` 4 (instead of `class_name`, cleverage/process-bundle#505).
* [#318](https://github.com/cleverage/ui-process-bundle/issues/318) `CleverAgeUiProcessBundle` extends `AbstractBundle`: the configuration tree (`configure()`), the configuration of the other bundles (`prependExtension()`) and the loading of the services (`loadExtension()`) move from the internal `Configuration` and `CleverAgeUiProcessExtension` classes, removed, to the bundle, and the service definitions are written in PHP (`config/services/*.php`, analysed by PHPStan, Rector and PHP-CS-Fixer) instead of YAML (cleverage/process-bundle#277). Same service ids and definitions. The default of `logs.database_level` and `logs.file_level` is `null` in the configuration tree (`config:dump-reference`, `debug:config`), resolved when the services are loaded to `Debug` in the `dev` environment and to `Info` otherwise, as before; an explicit `null` now selects this default (it was rejected). Update documentation and tests.
* [#330](https://github.com/cleverage/ui-process-bundle/issues/330) Documentation: SQLite is not a supported database (MySQL / MariaDB and PostgreSQL only), the reference no longer mentions it (database space, entity manager of the process executions, context filter of the logs list). The Docker image of the bundle installs the PDO MySQL and PostgreSQL drivers, to run the migrations on them locally.

## Fixes
* [#328](https://github.com/cleverage/ui-process-bundle/issues/328) `easycorp/easyadmin-bundle` 5.0.2 or later is required: with 5.0.0 and 5.0.1, the confirm button of the confirmation modal of the actions rendered as a POST form ("Stop the process" and "Mark as failed" of the process executions list, "Generate Token" of the users) sent no request.

v3.7
------

## Changes
* [#311](https://github.com/cleverage/ui-process-bundle/issues/311) Documentation: the installation (workers) mentions that a single `scheduler_cron` worker must run unless symfony/lock is installed (with a lock store shared between the hosts of the workers).
 
## Fixes
* [#307](https://github.com/cleverage/ui-process-bundle/issues/307) The buffered log records are written to the database at the end (or failure) of the process of the execution only, no longer at the end of each of its sub-processes (e.g. a `ProcessExecutorTask` in a loop: one transaction per iteration, 1000 iterations took 10.5 s instead of 2.9 s). Update documentation, add tests.
* [#305](https://github.com/cleverage/ui-process-bundle/issues/305) Database logs: the strings of the context of a log record are limited to 65536 characters (followed by ` [...] (over 65536 characters, <count> total, truncated)`), as its arrays (#271): a larger string (e.g. the content of a file) over the maximum packet size of the database made the insertion of the log records written with it fail, and closed the connection shared with the process tasks. Update documentation, add tests.
* [#303](https://github.com/cleverage/ui-process-bundle/issues/303) Logs list: the context filter also searches the value as encoded in JSON by Doctrine (internal `LogTextFilter`): PostgreSQL, MariaDB and SQLite keep the JSON as written (`/` written `\/`, `"` written `\"`, non-ASCII characters written `\uXXXX`), a search containing such characters (e.g. a path) found nothing there. Update documentation, add tests.
* [#299](https://github.com/cleverage/ui-process-bundle/issues/299) `DoctrineProcessHandler`: below the `Error` level, a log record counted in the report is inserted right away at most every `process_execution.heartbeat_interval` seconds (new `setWriteRightAwayInterval()`), otherwise with the next ones: since 3.5, each warning was inserted with the report of the execution in a transaction of its own (5000 warnings: 60 s instead of 8 s). The records from the `Error` level are still inserted right away. Update documentation, add tests.
* [#301](https://github.com/cleverage/ui-process-bundle/issues/301) The `pb_ui_file_filter` and `pb_ui_orm_filter` Monolog handlers accept the level of the handler they wrap (`file_level`, `database_level`, set by the new internal `MonologFilterLevelPass`) instead of every level: the Monolog processors no longer run for the records written by none of them, e.g. the debug record of each task execution. Update documentation, add tests.

v3.6
------

## Changes
* [#297](https://github.com/cleverage/ui-process-bundle/issues/297) Documentation: while a task keeps a transaction open, the heartbeat locks the row of the execution (the "Stop" and "Mark as failed" actions wait for it); a log record with a large context exhausts the memory in the dev environment.
* [#288](https://github.com/cleverage/ui-process-bundle/issues/288) Documentation: the examples use the `form` option instead of the deprecated `entrypoint_type` and `default` UI options.
* [#286](https://github.com/cleverage/ui-process-bundle/issues/286) Documentation: troubleshooting entry for the database error of every process execution until the migrations of the bundle are executed.
* [#282](https://github.com/cleverage/ui-process-bundle/issues/282) New migration: `idx_process_execution_code_start_date` index on `process_execution (code, start_date)`, used by the "last execution" query of each process of the process list (0.45 s per process with 500 000 executions, 0.002 s with the index).
* [#270](https://github.com/cleverage/ui-process-bundle/issues/270) Documentation: the PHP CLI (workers, commands) and the web server must use the same `date.timezone`: the dates of the executions are stored without timezone, a running execution was displayed as "Not responding" when the web server is ahead of the worker.
* [#264](https://github.com/cleverage/ui-process-bundle/issues/264) Documentation: with the Doctrine transport, a process running longer than the `redeliver_timeout` of the `execute_process` transport (3600 seconds by default) is executed again, in parallel, by another worker, as the process of a killed worker; set a longer `redeliver_timeout`, or consume with `--keepalive` (Symfony 7.3+).
* [#266](https://github.com/cleverage/ui-process-bundle/issues/266) Scheduler: when symfony/lock is installed (new `suggest`), the schedule of the UI schedules is locked (`cleverage_ui_process.scheduler.cron` resource of the `lock.factory` service): with several `scheduler_cron` workers, only the one holding the lock sends the messages, each due schedule was executed once per worker. `CronScheduler` (internal) takes an optional `LockFactory`. Document that a single worker must run without symfony/lock, and that the lock store must be shared between hosts. Update documentation, add tests.
* [#268](https://github.com/cleverage/ui-process-bundle/issues/268) Documentation: several `execute_process` workers may execute the same process at the same time (launched twice, schedule due again while its previous execution is not over), as the command line; a process that must not run twice at the same time must protect its outputs.

## Fixes
* [#295](https://github.com/cleverage/ui-process-bundle/issues/295) `DoctrineProcessHandler::__destruct()`: a failure of the writing of the pending log records and changes (e.g. missing database driver) is reported on the logger of the handler, instead of a fatal error at the end of the script. Add tests.
* [#292](https://github.com/cleverage/ui-process-bundle/issues/292) Logs list: the message and context filters are case-insensitive on every database (`LOWER()`, internal `LogTextFilter`, was `LogContextFilter`): `LIKE` is case-sensitive on PostgreSQL, and on the JSON context of MySQL and MariaDB (binary collation). Document the cost of the list on large `log_record` tables and the need for a regular purge in production. Update documentation, add tests.
* [#284](https://github.com/cleverage/ui-process-bundle/issues/284) `ProcessExecutionRepository::hasLogs()` reads the first log record only instead of counting all of them, for each row of the executions list (0.83 s for an execution with 2 million log records).
* [#280](https://github.com/cleverage/ui-process-bundle/issues/280) Launch form: French translations of the messages of the free context keys and of the values that cannot be converted, which are translated in the `validators` domain (they were never translated). Add tests.
* [#278](https://github.com/cleverage/ui-process-bundle/issues/278) The API token of the users is generated with `random_bytes()` (32 hexadecimal characters, as before) instead of `md5(uniqid(date('YmdHis')))`. Add tests.
* [#276](https://github.com/cleverage/ui-process-bundle/issues/276) `LaunchFormsCacheWarmer`: the launch form of a process launched with the `form` mode is checked without the `form` option too (deprecated options): e.g. a reserved `execution_user` key in `default.context` passed the warmup, and the launch page failed. Update documentation, add tests.
* [#260](https://github.com/cleverage/ui-process-bundle/issues/260) `LaunchFormsCacheWarmer`: the keys of the options of a process other than `ui`, `notification` and `logs` are ignored (internal `ProcessConfigurationsManager::checkOptions()`), as by the getters: the options of a process are free, other bundles or the application may read their own, and such a key made `cache:clear` / `cache:warmup` of the whole application fail since 3.5. Update documentation and tests.
* [#262](https://github.com/cleverage/ui-process-bundle/issues/262) `cache:clear` no longer fails in prod with `DoctrineMetadataCacheWarmer must load metadata first`: the `ProcessExecutionRepository` service is lazy, its constructor loaded the metadata of `ProcessExecution` when the kernel booted (the Monolog handlers of the bundle depend on it). Add tests.
* [#271](https://github.com/cleverage/ui-process-bundle/issues/271) Database logs: the arrays of the context of a log record are limited as in the log file (Monolog `NormalizerFormatter`): 1000 items, 9 levels deep. An unbounded context (e.g. the output of an aggregator) was stored whole, and over the maximum packet size of the database, it made the insertion of the log records written with it fail. Update documentation, add tests.
* [#274](https://github.com/cleverage/ui-process-bundle/issues/274) PostgreSQL: the context filter of the logs list no longer returns a 500 error (`operator does not exist: json ~~ unknown`): the new internal `LogTextFilter` converts the JSON column to text on PostgreSQL. The CI runs the functional test of the logs list on MySQL, MariaDB and PostgreSQL. Update documentation, add tests.

v3.5
------

## Changes
* [#160](https://github.com/cleverage/ui-process-bundle/issues/160) Launch form: full control over the fields of the launch form through the new `form` UI option.
  * `form.input` and `form.context.<key>`: `type` (the FQCN of a form type), `options` (the form type options, with `constraints`) and `default` (the initial value; an enum case given with `!php/enum` for an `EnumType`). The declared context fields are not required by default.
  * `form.allow_extra_context` (default `true`): free key/value context pairs for the undeclared keys. A free pair whose key is a declared field is reported as a validation error (new `reserved_keys` option of `ProcessContextType`).
  * `form.constraints`: the constraints of the whole form.
  * The typed values of the form are converted into process values after the validation (enums, dates, date intervals, `Stringable` objects); a value that cannot be converted is reported as an error of its field.
  * The structure of the launch forms is checked on `cache:clear` / `cache:warmup` (internal and optional `LaunchFormsCacheWarmer`, skipped by `--no-optional-warmers`); the form itself (form type options, default values, constraint validators) is built when the launch form is displayed.
  * The `form` option is only resolved by the launch page (internal `ProcessConfigurationsManager::getLaunchFormOptions()` and `LaunchFormOptionsResolver`): `getUiOptions()` does not resolve it, the process list and the executions list do not depend on the launch form.
  * The free context pairs of the launch form are named `launch[context][extra][<index>][key|value]` (was `launch[context][<index>][key|value]`): the `context` child of `LaunchType` is a compound `FormType` (form theme blocks `_launch_context_extra_entry_*`). The duplicated keys of `default.context` are merged (the last one wins).
  * Deprecate the `entrypoint_type` (use `form.input.type`), `default` (use `form.input.default` and `form.context.<key>.default`) and `constraints` (use `form.constraints`) UI options, folded into `form` until 4.0; their deprecation is triggered each time the launch form of such a process is displayed.
  * Add documentation, an upgrade guide and tests.
* [#251](https://github.com/cleverage/ui-process-bundle/issues/251) New `cleverage:ui-process:purge-uploaded-files` command: it deletes the files sent as input of a process (launch form, HTTP API) left in the upload directory (dispatch failure, worker killed, message removed from the failure transport...), older than the retention of the new `cleverage_ui_process.uploaded_files_max_days` parameter (`null` by default: kept). Only the files named as the bundle names them, directly in the upload directory, are deleted. Update documentation, add tests.
* [#244](https://github.com/cleverage/ui-process-bundle/issues/244) New `process_execution.entity_manager` option: the name of the Doctrine entity manager writing the process executions, their logs (`DoctrineProcessHandler`) and their heartbeat (`ProcessExecutionStopChecker`), the default one by default (unchanged). An entity manager on a connection of its own isolates them from the process tasks: a task reading with an unbuffered query failed as soon as the log records were inserted, and a transaction rolled back by a task rolled back the log records too. `ProcessExecutionRepository` takes the name of its entity manager (new optional `$managerName` argument), reset by its name when it has been closed. Update documentation, add tests.
* [#242](https://github.com/cleverage/ui-process-bundle/issues/242) Documentation: non-interactive install with Symfony Flex, the recipes of the bundle and of `cleverage/process-bundle` being in `recipes-contrib` (`allow-contrib`, `recipes:install`).

## Fixes
* [#257](https://github.com/cleverage/ui-process-bundle/issues/257) `ProcessConfigurationsManager`: `getUiOptions()`, `getNotificationOptions()` and `getLogsOptions()` resolve their own option only, the other options of the process (and any other key next to them) are ignored: the three options were resolved together, so an invalid one broke the others (e.g. an invalid `ui` option made the notification fail at the end of the execution, the console command exiting with `1` after the process succeeded, and `cleverage:ui-process:purge-logs` fail as a whole). An invalid `notification` option is logged at the end of the execution without changing its result, an invalid `logs` option makes `purge-logs` use the retention of the bundle for this process, with a warning. The options of every process (`ui` except `form`, `notification`, `logs`, no other key) are checked on `cache:clear` / `cache:warmup` by the optional `LaunchFormsCacheWarmer` (new internal `ProcessConfigurationsManager::checkOptions()`), with a message naming the process. Update documentation, add tests.
* [#256](https://github.com/cleverage/ui-process-bundle/issues/256) Launch form: the `execution_user` context key is always the email of the connected user. A free context pair `execution_user` is reported as a validation error on its key (new `reserve_execution_user` option of `ProcessContextType`), and a `form.context.execution_user` field or a `default.context` row with this key is rejected with the configuration, as reserved: the context of the form was merged after it, so a free pair replaced the connected user in the context of the process and of its execution. Update documentation, add tests.
* [#254](https://github.com/cleverage/ui-process-bundle/issues/254) A context that cannot be encoded in JSON (e.g. a value of a multipart request of the launch form or of the HTTP API that is not valid UTF-8) no longer makes the process fail before it starts (HTTP API: `500` with the Doctrine message, no process execution recorded): the context of the process execution is stored as the one of the log records (#230), its invalid UTF-8 sequences replaced by `U+FFFD` and its values which cannot be encoded replaced by `null`. Update documentation, add tests.
* [#250](https://github.com/cleverage/ui-process-bundle/issues/250) `cleverage:ui-process:purge-logs` no longer fails as a whole when a process has an invalid configuration (e.g. an unknown task in its `outputs`): its logs are purged with the retention of the bundle configuration, with a warning naming the process, and the other processes are purged. With `cleverage/process-bundle` 5.5, whose process listing fails on such a process, the processes having recorded executions are purged. Update documentation, add tests.
* [#245](https://github.com/cleverage/ui-process-bundle/issues/245) `DoctrineProcessHandler`: a log record counted in the report of the process execution (`logs.report_increment_level`, warnings by default) is inserted in database right away with the buffered ones (unless changes of the process tasks are pending in the entity manager), and a shutdown function inserts the buffered log records and saves the report of the current process execution after a fatal error (e.g. maximum execution time exceeded; the memory limit is raised by 32 MiB after it is exceeded): up to 499 log records, including the last errors, were never inserted, and the report stayed `[]`. Update documentation, add tests.
* [#246](https://github.com/cleverage/ui-process-bundle/issues/246) `ProcessHandler`: the control characters of the lines written in the log file of a process execution are escaped (C0 except the tabulation and the line feed, DEL, C1: `\x1B`, `\u{9B}`): the ANSI escape sequences coming from the processed data were interpreted by the terminal displaying the file (`cat`, `tail -f`), able to change the display, hide or forge lines. Update documentation, add tests.
* [#240](https://github.com/cleverage/ui-process-bundle/issues/240) `ProcessExecutionCrudController::downloadLogFile()` streams the log file (`BinaryFileResponse`) instead of loading it in memory: a log file bigger than the memory limit can be downloaded. The extension of a file uploaded with the launch form is reduced to its letters and digits (at most 16), and the client file name of a file uploaded with the HTTP API is truncated to keep the written file name under 255 bytes: a long name could not be written (500 for the launch form, 422 for the HTTP API as if the process code was missing). `ProcessEventSubscriber` detaches the ended process execution from the entity manager (new `ProcessExecutionManager::detachLastProcessExecution()` and `ProcessExecutionRepository::detach()`): without a reset of the services (processes executed in a loop, tests, FrankenPHP worker mode), the entity manager kept every ended execution. Update documentation, add tests.

v3.4.1
------

## Fixes
* [#228](https://github.com/cleverage/ui-process-bundle/issues/228) `ProcessExecuteHandler`, `ProcessExecuteController` (`cleverage_ui_process_http_execute`): only the files written by the launch form or the HTTP API for the execution are deleted (#209), flagged by the new `deleteInput` argument of `ProcessExecuteMessage` (`false` by default): a file of the upload directory given by its path (HTTP API, text input of the launch form, schedule, default input) is no longer deleted. A message failing in a Messenger worker keeps its file while it will be retried or when it is sent to a failure transport (`messenger:failed:retry`), new internal `UploadedFileSubscriber`. The file uploaded with a request rejected by the HTTP API (422) is deleted. The messages queued by 3.4 have no flag: their file is no longer deleted by the worker, it may need a manual cleanup of the upload directory (`cleverage_ui_process.upload_directory`). Update documentation, add tests.
* [#229](https://github.com/cleverage/ui-process-bundle/issues/229) Login throttling of the `main` firewall (#207, #222): the requests of the HTTP API (`HttpProcessExecutionAuthenticator`) are no longer counted, on every firewall with a login throttling (`LoginThrottlingPass` decorates its limiter, the firewall settings still apply to the login form): failed logins blocked a valid API token, and invalid tokens blocked the login form of the IP address. `login_throttling: false` in the application `main` firewall disables it (it was enabled again by the bundle). With `framework.rate_limiter: false`, an explicit error tells how to fix the configuration instead of "Parent definition "limiter" does not exist". `HttpProcessExecutionAuthenticator::onAuthenticationFailure()` answers the message key of the exception, instead of an empty message when there were too many attempts. Update documentation, add tests.
* [#230](https://github.com/cleverage/ui-process-bundle/issues/230) `DoctrineProcessHandler`, `LogRecord`: a log record with an invalid UTF-8 sequence in its message or its context (e.g. a Latin-1 file imported), or with a message longer than the column in code points (`LogRecord` truncated it to 512 graphemes: emojis, combining marks), no longer makes the insertion of the logs in database fail: the invalid sequences are replaced (and the NUL characters of the message removed) and the message is truncated to 512 code points. When the insertion of the log records fails anyway, they (up to 500) are dropped and the failure is logged on the `cleverage_process` channel, instead of making the process fail (on the 500th record, even with `error_strategy: skip`) or preventing the status of its execution from being saved at its end (left `started`, the command exiting with `1`); a failure of a flush also writing pending changes of the process tasks (the entity manager is shared) is not caught, as before. Update documentation, add tests.
* [#234](https://github.com/cleverage/ui-process-bundle/issues/234) Notifications: a process execution stopped on purpose by a `StopTask` with log levels counted in its report (`logs.report_increment_level`) triggers `finish_with_report`, notified by default, instead of `stopped`, not notified by default (#220): a process logging errors then stopping on purpose is notified again, as before 3.4. Without such log levels, or when stopped from the UI, it still triggers `stopped`. Update documentation, add tests.

v3.4
------

## Changes
* [#226](https://github.com/cleverage/ui-process-bundle/issues/226) Require `cleverage/process-bundle` `^5.5` (`ProcessEvent::isProcessStopped()`, #220): the compatibility code with process-bundle 5.4 is removed.
* [#220](https://github.com/cleverage/ui-process-bundle/issues/220) A process stopped on purpose by a `StopTask` (e.g. not going on when the source file does not exist) is recorded with the `stopped` status, and notified as `stopped`, instead of `finish`. Uses `ProcessEvent::isProcessStopped()` of `cleverage/process-bundle` 5.5 (cleverage/process-bundle#337). Update documentation, add tests.
* [#207](https://github.com/cleverage/ui-process-bundle/issues/207) The `main` firewall configured by the bundle (`security.configure_firewall`) limits the login attempts (Symfony `login_throttling`, default settings: 5 failed attempts per minute for a username and an IP address, 25 for an IP address); the settings can be changed in the application firewall. Require `symfony/rate-limiter`. Update documentation and tests.
* [#186](https://github.com/cleverage/ui-process-bundle/issues/186) `ProcessExecuteController`, `ProcessExecuteHandler`, `LaunchType`, `ProcessConfigurationsManager` and `IsValidProcessCodeValidator` are typed on `ProcessManagerInterface` / `ProcessConfigurationRegistryInterface` (process-bundle 5.4) instead of the concrete classes, `@final since 5.4`: the process manager and the process configuration registry can be decorated or replaced for the UI.
* [#209](https://github.com/cleverage/ui-process-bundle/issues/209) The files sent as input of a process (launch form, HTTP API) are deleted from the upload directory once the process has been executed, successfully or not (they were kept forever). Set the new `cleverage_ui_process.delete_uploaded_files` parameter to `false` to keep them. Update documentation, add tests.
* [#216](https://github.com/cleverage/ui-process-bundle/issues/216) Cookbooks with task codes, application `upload_directory` parameter left alone, deprecation notice for the unused `$translator` argument, scheduler log levels.

## Fixes
* [#222](https://github.com/cleverage/ui-process-bundle/issues/222) The login throttling of the `main` firewall (#207) is added after the application configuration, with the rest of the firewall, instead of before: an application declaring another firewall (e.g. the `dev` firewall of the Symfony recipe) could no longer boot ("You are not allowed to define new elements for path "security.firewalls""). The application settings of `login_throttling` are kept. Update documentation and tests.

v3.3.1
------

## Changes
* [#202](https://github.com/cleverage/ui-process-bundle/issues/202) Documentation: the context of a process is visible to every user (stored in its execution and its log records), do not pass secrets in it; a password given as argument of `cleverage:ui-process:user-create` is visible in the process list and the shell history.
* [#138](https://github.com/cleverage/ui-process-bundle/issues/138) Installation documentation: describe the Symfony Flex recipe, which registers the bundle, imports the bundle controllers routes (`config/routes/clever_age_ui_process.yaml`, the EasyAdmin routes being imported by the EasyAdmin recipe) and creates `config/packages/clever_age_ui_process.yaml`, and the manual setup without Flex.

## Fixes
* [#200](https://github.com/cleverage/ui-process-bundle/issues/200) `UserCrudController::generateToken()`: reserved to `ROLE_ADMIN` (`403`), as the users, and `404` for an unknown user: the action relied on EasyAdmin not loading the entity for a user without the entity permission (a `500`).
* [GHSA-jwvw-9x95-x352](https://github.com/cleverage/ui-process-bundle/security/advisories/GHSA-jwvw-9x95-x352) LaunchAction: a process without form (`ui_launch_mode: modal` or `~`) is launched by a POST request with a CSRF token only (a GET request answers `405`, an invalid token `403`), and the launch URL of an unknown or private process answers `404`, as with the HTTP API and the scheduler: a link on another site made a logged-in user launch a process, and any user could launch a private process. The confirmation of the modal and the "Launch" action of `ui_launch_mode: ~` are POST forms.
* [GHSA-m5c8-mc3j-px8f](https://github.com/cleverage/ui-process-bundle/security/advisories/GHSA-m5c8-mc3j-px8f) ProcessExecutionCrudController, LogRecordCrudController: disable the new, edit, delete and batch delete actions (`403`), only hidden until now: any user could delete the process executions and their logs.

v3.3
------

## Changes
* Require `cleverage/process-bundle` `^5.4`.
* Please follow [UPGRADE.md v3.3](UPGRADE.md#v33)
* [#196](https://github.com/cleverage/ui-process-bundle/issues/196) Prefix the global names of the bundle, as required by the Symfony best practices for bundles: new `cleverage_ui_process.upload_directory` parameter, the `upload_directory` parameter is deprecated (when the application still sets it, its value is used with a deprecation, unless the new parameter is also set; new internal `UploadDirectoryParameterPass`); the Twig functions `log_label`, `log_translation`, `log_css_class`, `get_last_execution_date`, `get_process_source`, `get_process_target`, `resolve_ui_options` and the Twig filter `md5` are prefixed with `cleverage_ui_process_`, the former names are deprecated. The former names will be removed in 4.0. Update documentation and UPGRADE.md, add tests.
* [#194](https://github.com/cleverage/ui-process-bundle/issues/194) The tables and columns of the entities have explicit names, those created by the migrations of the bundle: the schema no longer depends on the Doctrine naming strategy of the application (the `underscore_number_aware` strategy is no longer a prerequisite; with the Doctrine default one, the indexes referenced missing columns). Same names with the `underscore` / `underscore_number_aware` strategies, no new migration. Update documentation, add tests.
* [#190](https://github.com/cleverage/ui-process-bundle/issues/190) Add aliases named after their class to `ProcessExecutionManager`, `ProcessConfigurationsManager`, `ProcessExecutionRepository` and `ProcessScheduleRepository` (as the Monolog handlers): they can be autowired. Update documentation, add tests.
* [#192](https://github.com/cleverage/ui-process-bundle/issues/192) The controllers and the HTTP value resolver are defined explicitly, without autowiring nor autoconfiguration (Symfony best practices for bundles, as [cleverage/process-bundle#149](https://github.com/cleverage/process-bundle/issues/149)): same arguments, tags and calls. The `$context` binding of the controllers no longer registers the `AdminContextFactory` service for the `AdminContext $context` arguments of the EasyAdmin actions (never used: EasyAdmin resolves the context first). Add tests.
* [#187](https://github.com/cleverage/ui-process-bundle/issues/187) Composer: require PHP `^8.2` instead of `>=8.2` (PHP 9 is no longer accepted before being tested), remove the authorization of the `symfony/flex` plugin, which is not required (the CI installs it globally), as [cleverage/process-bundle#319](https://github.com/cleverage/process-bundle/issues/319).
* [#181](https://github.com/cleverage/ui-process-bundle/issues/181) Fix the deprecations revealed by the tests, which now fail on deprecations: `ProcessExecutionRepository::getLastProcessExecution()` passes the `\SortDirection` enum to `orderBy()` when doctrine/orm accepts it (3.7 or later, where a string direction is deprecated, [#152](https://github.com/cleverage/ui-process-bundle/issues/152)); `ProcessExecutionRepository::hasLogs()` counts the log records without an arbitrary join (`WITH` deprecated by doctrine/orm 3.7, same result); the date filters of the log records (`createdAt`) and of the process executions (`startDate`) use the `single_text` widget (not configuring it is deprecated by Symfony 6.4, already the default since Symfony 7.0); `User::eraseCredentials()` is marked `#[\Deprecated]`, as required by Symfony 7.3 (with Symfony 6.4 and PHP 8.4 or later, which still call it, set `security.erase_credentials: false` to avoid the deprecation).
* [#180](https://github.com/cleverage/ui-process-bundle/issues/180) Define the public API (Symfony BC promise, as [cleverage/process-bundle#279](https://github.com/cleverage/process-bundle/issues/279)): `ProcessExecutionManager`, `ProcessExecutionRepository`, `ProcessScheduleRepository`, `ProcessExecuteMessage`, `ProcessExecutionNotification` and `CleverAgeUiProcessBundle` are marked `@final since 3.3`, they will be `final` in 4.0: extending them triggers a deprecation with the Symfony `DebugClassLoader`. The entities stay open (overriding them: [#37](https://github.com/cleverage/ui-process-bundle/issues/37)). The infrastructure classes are marked `@internal`: the extension, `Configuration`, the commands, the controllers, the EasyAdmin fields and filters, the form types, the Messenger handlers, the Monolog handlers, `HttpProcessExecuteValueResolver`, `HttpProcessExecutionAuthenticator`, `ProcessExecutionStopChecker`, `CronScheduler`, `ProcessEventSubscriber` and the Twig extensions, runtimes and components.
* [#179](https://github.com/cleverage/ui-process-bundle/issues/179) `CleverAgeUiProcessExtension::findServices()` loads the service definition files with a glob pattern instead of a `Finder` (same files, as [cleverage/process-bundle#271](https://github.com/cleverage/process-bundle/issues/271)). Add tests.
* [#172](https://github.com/cleverage/ui-process-bundle/issues/172) Prefix the route names of the bundle with `cleverage_ui_process_`, as required by the Symfony best practices for bundles: `cleverage_ui_process_login`, `cleverage_ui_process_logout`, `cleverage_ui_process_list`, `cleverage_ui_process_launch`, `cleverage_ui_process_http_execute`, and the dashboard `cleverage_ui_process`, so that the routes generated by EasyAdmin for the CRUD pages are `cleverage_ui_process_<crud>_<action>`. The former names (`process`, `process_<crud>_<action>`, `process_login`, `process_logout`, `process_list`, `process_launch`, `http_process_execute`) are deprecated route aliases (new `config/routes/deprecated_aliases.yaml`, loaded by the documented import, and internal `DeprecatedEasyAdminRouteAliasLoader` for the routes generated by EasyAdmin), removed in 4.0; `?routeName=<former name>` URLs keep working. Document that `easyadmin.routes` generates the routes of every dashboard. Update documentation and UPGRADE.md, add tests.
* [#166](https://github.com/cleverage/ui-process-bundle/issues/166) Doctrine ORM 2: the entities have readonly properties (since v3.2), which the legacy proxies of ORM 2 cannot handle (`Cannot unset readonly property ... from scope Proxies\__CG__\...` when an entity proxy is loaded). The container compilation now fails with an explicit message when ORM 2 is used without `doctrine.orm.enable_lazy_ghost_objects: true` (new internal `CheckDoctrineLazyGhostObjectsPass`); nothing changes with ORM 3. Update documentation, add tests.
* [#164](https://github.com/cleverage/ui-process-bundle/issues/164) Require `symfony/polyfill-php83`, `symfony/polyfill-php84` and `symfony/polyfill-php85`: the functions of PHP 8.3 to 8.5 (`json_validate()`, `array_find()`, `array_first()`...) can be used while supporting PHP 8.2 (see `CONTRIBUTING.md`). Rector is configured for PHP 8.2 (was 8.5, which allowed it to introduce PHP 8.3+ functions without polyfill) with the `PHP_POLYFILLS` set (`withPhpSets()` without argument), it does not change the code. `array_last()` replaces `end()` in a test. Tests: lazy ghost proxies with Doctrine ORM 2 (now installed by the lowest dependencies job), as configured by the Symfony recipe: the legacy proxies cannot unset the readonly properties of the entities.
* [#158](https://github.com/cleverage/ui-process-bundle/issues/158) CI: test the lowest versions allowed by `composer.json` (`--prefer-lowest`, PHP 8.2). Require `symfony/scheduler` ^6.4.44 || ^7.4.17 || ^8.1.5: the `every` expressions validation (`EveryExpressionValidator`) relies on the `PeriodicalTrigger` rejecting the intervals that do not move the run date forward or resolve to zero seconds (older versions loop forever on e.g. "yesterday", and fail with a `TypeError` on an invalid expression). `ProcessExecutionDurationFilter`: the number of seconds is cast to an integer and inlined in the DQL instead of being bound as a parameter (#111): with DBAL 3, the SQLite platform puts the `SECOND` intervals inside a string literal, so the parameter was never bound ("column index out of range" error on SQLite with DBAL 3).
* [#156](https://github.com/cleverage/ui-process-bundle/issues/156) `LogRecord::contextIsEmpty()` (deprecated since v3.1, use `hasContextInfo()`) triggers a deprecation at runtime with `trigger_deprecation()` (`symfony/deprecation-contracts`, now required). Add tests.
* [#154](https://github.com/cleverage/ui-process-bundle/issues/154) Add a `.gitattributes`: the development files (`.docker/`, `.github/`, `tests/`, quality tools and PHPUnit configurations, `Makefile`) are no longer part of the archive installed by Composer (`dist`), remove the unused `package.json` (Webpack Encore leftover of the Symfony skeleton: no `webpack.config.js`, no `assets/`).
* [#149](https://github.com/cleverage/ui-process-bundle/issues/149) Clean up composer.json: remove the unused `symfony/dotenv`, `symfony/runtime`, `ext-ctype` and `ext-iconv` requirements (applications relying on the bundle to install `symfony/dotenv` / `symfony/runtime` must require them, as the Symfony skeleton does); replace `doctrine/common` by `doctrine/collections` (only `ArrayCollection` is used); require `twig/twig`, `symfony/twig-bundle`, `psr/log`, `doctrine/persistence`, `doctrine/migrations` and `symfony/event-dispatcher-contracts`, used directly but only installed transitively; add `twig/extra-bundle` and `symfony/property-access` (used by the tests) to the dev requirements.
* [#150](https://github.com/cleverage/ui-process-bundle/issues/150) Require `symfony/monolog-bundle` and `monolog/monolog`, used directly by the bundle (log handlers, `monolog` configuration prepended, `monolog.logger` tags) but only installed through `cleverage/process-bundle`, which may stop requiring MonologBundle (cleverage/process-bundle#269).

## Fixes
* [#185](https://github.com/cleverage/ui-process-bundle/issues/185) `Version20261005120000` migration (#97), MySQL (MariaDB shares the same code): `foreign_key_checks` is disabled around the change of `log_record.process_execution_id` to `NOT NULL`, the foreign key is kept as is. Without a strict SQL mode (neither `STRICT_TRANS_TABLES` nor `STRICT_ALL_TABLES`), MySQL makes the column `NOT NULL` with `ALGORITHM=COPY`, which is refused on a foreign key column while `foreign_key_checks` is enabled: the migration failed with "1832 Cannot change column 'process_execution_id': used in a foreign key constraint 'FK_8ECECC333DAC0075'". Same resulting schema. If the migration failed, run the migrations again after the update; if the workaround of #185 was applied (`doctrine:migrations:version ... --add`), there is nothing to do. CI: the migrations are also run on MySQL without a strict SQL mode.
* [#174](https://github.com/cleverage/ui-process-bundle/issues/174) Long-running workers (Messenger, scheduler): `ProcessExecutionManager` implements `ResetInterface` (`kernel.reset` tag), its current and last process executions are reset between two messages; `DoctrineProcessHandler` drops the log records not written at the end of the previous execution on `reset()` (`kernel.reset` tag). `ProcessEventSubscriber` forgets the ended process execution (and closes its log file) even when it cannot be saved: the next process executed by the worker was attached to it. Add tests.
* [#173](https://github.com/cleverage/ui-process-bundle/issues/173) Fix the hard-coded URLs: the page displayed after the login is generated from the dashboard route (was `/process`: wrong when the routes are imported with a `prefix`, or the application is served from a sub-directory), and the logo URL is built by the Asset component (base path, `framework.assets.base_urls`, version strategy; absolute URLs kept as is; was `/<logo_path>`). New `ProcessDashboardController` constructor argument (`Symfony\Component\Asset\Packages`, autowired). Require `symfony/asset`, used directly. Add tests.
* [#171](https://github.com/cleverage/ui-process-bundle/issues/171) Configuration: `config:dump-reference clever_age_ui_process` and `debug:config clever_age_ui_process` no longer fail (`CleverAgeUiProcessExtension::getConfiguration()` gives the kernel environment to `Configuration`, so the PHP config builder is generated too); the options are documented with `info()`. The `logs.database_level`, `logs.file_level` and `logs.report_increment_level` options are validated when the container is compiled, an invalid level no longer makes every process execution fail at runtime (environment variables are still allowed, checked at runtime). Update documentation, add tests.
* [#169](https://github.com/cleverage/ui-process-bundle/issues/169) Security: the configuration added by the bundle to the `security` extension (`process_user_provider` user provider, provider, login form, logout and API token authenticator of the `main` firewall) overrides the application one, it can now be disabled with the new `security.configure_firewall` option (default `true`, same behaviour as before; `false`: no `security` configuration is added, the application configures the provider and the firewall, e.g. a firewall dedicated to the UI). The `monolog`, `doctrine_migrations` and `security` configurations are skipped when the bundle is not enabled, instead of a `LogicException`. The documentation no longer says that these configurations are prepended (only the Messenger one is). Update documentation, add tests.

v3.2
------

## Changes
* [#142](https://github.com/cleverage/ui-process-bundle/issues/142) Scheduler: a schedule can be disabled (`ProcessSchedule::$enabled`, default `true`, switch in the schedules list; `Version20261013120000` migration adding `process_schedule.enabled`, the existing schedules are enabled). Disabled schedules are not loaded by the `scheduler_cron` worker; when a schedule is due, `CronProcessMessageHandler` reads it again from the database (new optional `$repository` and `$logger` arguments, `ProcessScheduleRepository::findFresh()`), so that a schedule disabled or deleted after the worker has started is not run, and its current input and context are used. Enabling a schedule again still requires restarting the worker. Add documentation and tests.
* [#143](https://github.com/cleverage/ui-process-bundle/issues/143) Stop a running process execution from the UI: "Stop the process" action (POST, with confirmation) on the `started` executions, recording a stop request (`ProcessExecution::$stopRequestedAt`). The new `ProcessExecutionStopChecker` (a stop checker of cleverage/process-bundle#266, tag `cleverage_process.stop_checker`) reads it with DBAL before the task executions, at most every `process_execution.heartbeat_interval` seconds (new bundle configuration, default `5`): the process stops before its next task execution, with the new `stopped` status (`ProcessExecutionStatus::Stopped`, "Stop requested" displayed until then). New `stopped` notification status (`NotificationTrigger::Stopped`, not notified by default). Requires `cleverage/process-bundle` ^5.3. Add documentation and tests.
* [#144](https://github.com/cleverage/ui-process-bundle/issues/144) Detect the process executions whose process has been killed: the `ProcessExecutionStopChecker` updates the heartbeat of the running execution (`ProcessExecution::$heartbeatAt`); a `started` execution without activity for more than `process_execution.stale_after` seconds (new bundle configuration, default `900`) is displayed as "Not responding", and can be marked as failed ("Mark as failed" action, POST, with confirmation; its end date is its last activity; its process is not stopped). It can still be stopped: a process blocked in a long task call stops when the call returns. New `ProcessExecutionCrudController` optional `$staleAfter` constructor argument.
* [#143](https://github.com/cleverage/ui-process-bundle/issues/143) [#144](https://github.com/cleverage/ui-process-bundle/issues/144) `Version20261014120000` migration adding `process_execution.stop_requested_at` and `process_execution.heartbeat_at` (nullable).
* [#147](https://github.com/cleverage/ui-process-bundle/issues/147) Log retention: new `cleverage:ui-process:purge-logs` command (with `--dry-run`) deleting the log records (`log_record`, by batches) older than `logs.database_max_days` days and the log files (`<code>/<uuid>.log`) last modified more than `logs.file_max_days` days ago (new bundle configuration, default `null`: kept), both overridable by the new `logs` option of each process (`ProcessConfigurationsManager::getLogsOptions()`). The process executions are kept. Add documentation (including how to give the space back to the database after the first purge) and tests.

v3.1.1
------

## Changes
* [#18](https://github.com/cleverage/ui-process-bundle/issues/18) PHPStan level 10 (was 8), on `src` and `tests`: `LogProcessFilter::new()` `$label` typed as `TranslatableInterface|string|false|null` (the type of `setLabel()`), `LogRecord::$context` documented as `array<mixed>` (the Monolog context), conditional return type of `ProcessExecution::getReport()`.

## Fixes
* [#135](https://github.com/cleverage/ui-process-bundle/issues/135) HTTP API: a `context` given as a JSON string that does not decode to an array (`"1"`, `"true"`, `"\"abc\""`, `"null"`, `""`) is rejected with a `422` (`Context must be a JSON object or array.`); it gave a 500 (`TypeError`), whose message exposed the server paths with a synchronous execution. Add tests.

v3.1
------

## Changes
* [#81](https://github.com/cleverage/ui-process-bundle/issues/81) Add missing tests: functional tests of the UI and the HTTP API on a test application (SQLite, in-memory Messenger), unit tests of every class (DI, command, migrations, entities, managers, message handlers, scheduler, Monolog handlers, forms, EasyAdmin fields and filters, Twig, validators); `memory_limit` set to 512M for the test suite.
* [#83](https://github.com/cleverage/ui-process-bundle/issues/83) Remove `UploadAndExecuteAction` (route `process_upload_and_execute`), `ProcessUploadFileType` and `ProcessConfigurationValueResolver`: the action was broken and unreachable, file uploads are handled by `LaunchAction` (`entrypoint_type: file`).
* [#84](https://github.com/cleverage/ui-process-bundle/issues/84) Add `LogRecord::hasContextInfo()`, deprecate the misnamed `LogRecord::contextIsEmpty()` (it returns `true` when the context is not empty). Add tests.
* [#85](https://github.com/cleverage/ui-process-bundle/issues/85) `ProcessHandler`: default report increment level aligned on the bundle configuration (`Warning`); declare the `symfony/ux-twig-component` dependency. Add tests.
* [#48](https://github.com/cleverage/ui-process-bundle/issues/48) Executions list: the duration is rendered by the `@CleverAgeUiProcess/admin/field/duration.html.twig` template, so that its format can be changed by overriding the template instead of `ProcessExecutionCrudController` (the `$translator` argument of its constructor is no longer used: deprecated, will be removed in 4.0). Add tests.
* [#62](https://github.com/cleverage/ui-process-bundle/issues/62) Notify the end of the process executions with Symfony Notifier (optional `symfony/notifier` dependency): `notification` bundle configuration (`enabled`, default `false`; `statuses` among `failed`, `finish_with_report` (finished with log levels counted in its report), `finish`, default `[failed, finish_with_report]`; `channels`, default the notifier channel policy; `recipients`, default the notifier admin recipients), overridden by the `notification` option of each process. Add the `ProcessExecutionEndedEvent`, dispatched when a top-level process execution has ended and has been saved (new optional `$eventDispatcher` argument of `ProcessEventSubscriber`). Add documentation and a cookbook. Add tests.
* [#129](https://github.com/cleverage/ui-process-bundle/issues/129) CI: `migrations` job running the migrations on MySQL, MariaDB and PostgreSQL, with DBAL 3 and 4 (`migrate`, `doctrine:schema:validate`, `migrate first`, `migrate` again); console of the test application (`tests/App/bin/console`), database URL overridable with `DATABASE_URL` (SQLite by default).

## Fixes
* [#89](https://github.com/cleverage/ui-process-bundle/issues/89) `ProcessConfigurationsManager`: resolve the `ui.default` option with a normalizer instead of nested options defined with `setDefault()` (deprecated since symfony/options-resolver 7.3, removed in 8.0). With Symfony 8, a process launched with the UI form (`ui_launch_mode: form`) without `ui.default` no longer fails (`Cannot use object of type Closure as array`), and `ui.default` is validated again. Add tests.
* [#91](https://github.com/cleverage/ui-process-bundle/issues/91) `LoginController`: pass `error` and `last_username` (`AuthenticationUtils`) to the login template, so that a failed login displays the error message and keeps the email. Test updated.
* [#95](https://github.com/cleverage/ui-process-bundle/issues/95) `DoctrineProcessHandler`: detach the written `LogRecord` entities after each flush (the Monolog records were detached instead), so that the identity map no longer grows during long processes; `LogRecord::$processExecution` cascade reduced from `all` to `persist`, so that detaching a log record does not detach the current process execution (which would then be inserted again). Add tests.
* [#97](https://github.com/cleverage/ui-process-bundle/issues/97) Align the mapping and the schema created by the migrations: `ProcessSchedule::$input` mapped as `VARCHAR(255)` as created by the migrations (was `TEXT`); `Version20261005120000` migration (MySQL / MariaDB, PostgreSQL) making `log_record.process_execution_id` `NOT NULL` (log records without process execution are deleted) and `process_execution.context` nullable, as in the mapping.
* [#99](https://github.com/cleverage/ui-process-bundle/issues/99) Fix the migrations on PostgreSQL (they could not create a working schema): id columns created as identity columns (the sequences were not used: inserts failed with the IDENTITY generation), `process_schedule` created with the PostgreSQL syntax (`AUTO_INCREMENT` failed). PostgreSQL support documented.
* [#103](https://github.com/cleverage/ui-process-bundle/issues/103) When a process task clears the entity manager (shared with the UI bundle, e.g. `ClearEntityManagerTask`), the current process execution is attached again before being saved and before writing the logs: it was inserted again (an execution left `started` without logs, a duplicate one with the final status and all the logs). Add `ProcessExecutionManager::getManagedProcessExecution()` and `ProcessExecutionRepository::getManaged()`. When a process task closes the entity manager (Doctrine closes it after an error during a flush), it is reset (`ManagerRegistry::resetManager()`, new optional `ProcessExecutionRepository` argument) before saving the execution and writing the logs: the execution was left `started`, without end date nor logs. Add tests.
* [#105](https://github.com/cleverage/ui-process-bundle/issues/105) `LogProcessFilter` ("Process" filter of the logs): the process codes condition is added with `andWhere()` (`where()` replaced the search clause, whose parameters stayed bound: 500 when searching with this filter), and the "is not" comparison is applied (it was ignored: the logs of the process were displayed). Add tests.
* [#107](https://github.com/cleverage/ui-process-bundle/issues/107) `CronScheduler`: an error on a process schedule (e.g. `every 0 seconds`, accepted by the validator but not by the Symfony Scheduler) is logged and the schedule skipped; it skipped all the next schedules. Add tests.
* [#109](https://github.com/cleverage/ui-process-bundle/issues/109) `ProcessExecutionCrudController::downloadLogFile()`: 404 when the log file no longer exists (`file_get_contents()` warning: 500). Add tests.
* [#111](https://github.com/cleverage/ui-process-bundle/issues/111) `ProcessExecutionDurationFilter`: the filter values are bound as DQL parameters (they were concatenated in the DQL; not exploitable, the form field is numeric). Add tests.
* [#113](https://github.com/cleverage/ui-process-bundle/issues/113) HTTP API, synchronous execution: the error message is followed by the id of the process execution (`(process execution: <id>)`), to find its logs in the UI; add `ProcessExecutionManager::getLastProcessExecution()`. Add tests.
* [#117](https://github.com/cleverage/ui-process-bundle/issues/117) Schedule validators: `every` expressions checked as the Symfony Scheduler does (`PeriodicalTrigger`): expressions such as `0 seconds`, `yesterday` or `monday` were accepted but stopped the `scheduler_cron` worker, ISO 8601 durations (`PT1H`) were refused; message fixed ("is not a valid \"every\" expression"). A "hashed" cron expression is refused (500). No `TypeError` on `null`. Add tests.
* [#119](https://github.com/cleverage/ui-process-bundle/issues/119) Launch form: a context row without key is left out of the context (reported by its `NotBlank` constraint): it gave a 500 when the process has constraints on the context, and a PHP 8.5 deprecation (`null` array offset). Add tests.
* [#121](https://github.com/cleverage/ui-process-bundle/issues/121) `ListAction` / `LaunchAction`: accessed directly (`/process/list`, `/process/launch`), redirected to the dashboard (`/process?routeName=...`) instead of a 500. Add tests.
* [#123](https://github.com/cleverage/ui-process-bundle/issues/123) HTTP API: the parameters of the query string are also read without body, and `queue` is read from the query string (the form data takes precedence). Add tests.
* [#125](https://github.com/cleverage/ui-process-bundle/issues/125) `ProcessSchedule::getContext()` decodes a JSON string as an array; `User::getRoles()` no longer duplicates `ROLE_USER`; `symfony/expression-language` declared (used by `Assert\When`); the `underscore_number_aware` Doctrine naming strategy prerequisite is documented. Add tests.
* [#127](https://github.com/cleverage/ui-process-bundle/issues/127) `Version20261008120000` migration (MySQL / MariaDB, PostgreSQL): remove the `(DC2Type:...)` column comments created by the migrations when the type comments are not used (always with DBAL 4, `disable_type_comments` with DBAL 3): the schema was always reported as out of sync; with DBAL 3 using the type comments, they are kept. `UiOptions` PHPDoc: types instead of string literals (`'run': ?bool`, context rows `int|string`).

v3.0.2
------

## Fixes
* [GHSA-r3m7-69c2-2vmp](https://github.com/cleverage/ui-process-bundle/security/advisories/GHSA-r3m7-69c2-2vmp) ProcessScheduleCrudController: require `ROLE_USER`, so that the scheduler pages require an authenticated user again (since EasyAdmin 5, the `#[IsGranted]` of the dashboard does not apply to the CRUD routes); ProcessExecuteController: same attribute, as defense in depth. Add a test checking that every controller is protected.

v3.0.1
------

## Changes
* [#78](https://github.com/cleverage/ui-process-bundle/issues/78) Update quality stack: use Rector `withComposerBased()` sets (removed `SYMFONY_64` / `PHPUNIT_100` sets), declare used Symfony packages and PHPUnit range in composer.json, apply quality tools fixes
* [#80](https://github.com/cleverage/ui-process-bundle/issues/80) Add missing documentations: reference pages for bundle configuration, process UI options, users & security, process executions & logs, scheduler, HTTP API, console commands and messenger, cookbooks and troubleshooting. Harmonize and fix existing documentation.

## Fixes
* [GHSA-3f6c-2rqw-2rx3](https://github.com/cleverage/ui-process-bundle/security/advisories/GHSA-3f6c-2rqw-2rx3) HttpProcessExecutionAuthenticator: read the route from the request attributes, so that the `http_process_execute` endpoint requires a valid token again

v3.0
------

## Changes

* [#65](https://github.com/cleverage/ui-process-bundle/issues/65) Add support for PHP 8.5 and Symfony 8, update dependencies. Update PHPUnit configuration to version 12 schema and adjust coverage settings.
* [#65](https://github.com/cleverage/ui-process-bundle/issues/65) Mise à jour de la version de doctrine-fixtures-bundle pour inclure la compatibilité avec la version 4
* [#69](https://github.com/cleverage/ui-process-bundle/issues/69) Upgrade to EasyAdmin V5

## Fixes

* [#63](https://github.com/cleverage/ui-process-bundle/issues/63) Use preprendExtensionConfig instead of loadFromExtension to allow messenger config for execute_process transport
* [#67](https://github.com/cleverage/ui-process-bundle/issues/67) Fix Incorrect datetime persisted in the database log records

## BC break

* [#65](https://github.com/cleverage/ui-process-bundle/issues/65) Remove support for PHP 8.1 and Symfony 7.3
* Please follow [UPGRADE.md v3.0](UPGRADE.md#v30)

v2.3
------

## Changes

* [#60](https://github.com/cleverage/ui-process-bundle/issues/60) Upgrade to Symfony 7.3 & PHP 8.4

## Fixes

* [#57](https://github.com/cleverage/ui-process-bundle/issues/57) add arguments to pass username and password to cleverage:ui-process:user-create
* [#60](https://github.com/cleverage/ui-process-bundle/issues/60) Fix php version to >=8.1 according to cleverage/process-bundle
* [#60](https://github.com/cleverage/ui-process-bundle/issues/60) Fix PHP 8.1 restrictions

v2.2
------

## Changes

* [#54](https://github.com/cleverage/ui-process-bundle/issues/54) When Launch process via http request, add queue parameter which define if the process should be queued (default) or directly run

v2.1.1
------

## Fixes

* [#52](https://github.com/cleverage/ui-process-bundle/issues/52) Fix ProcessScheduleRepository definition to be bundled compliant

v2.1
------

## Fixes

* [#42](https://github.com/cleverage/ui-process-bundle/issues/42) composer require dragonmantank/cron-expression because CronExpressionTrigger needs it
* [#40](https://github.com/cleverage/ui-process-bundle/issues/40) Fix localisation issues
* [#45](https://github.com/cleverage/ui-process-bundle/issues/45) Implement store_in_database & [database|file]_level configuration. Update documentation with full configuration.


## Changes

* [#34](https://github.com/cleverage/ui-process-bundle/issues/34) Improve process launch using http call.
* [#33](https://github.com/cleverage/ui-process-bundle/issues/33) Add duration filter on Process Execution Crud.
* [#47](https://github.com/cleverage/ui-process-bundle/issues/47) Add Troubleshooting section on documentation

v2.0.2
------

## Fixes

* [#29](https://github.com/cleverage/ui-process-bundle/issues/29) HttpProcessExecutionAuthenticator is not used
* [#30](https://github.com/cleverage/ui-process-bundle/issues/30) Run process via http post request to http_process_execute does not work

## Changes

* [#25](https://github.com/cleverage/ui-process-bundle/issues/25) UX tweak: take all the width available
* [#27](https://github.com/cleverage/ui-process-bundle/issues/27) UX Tweak: make the process listing more consistant with the other cruds

v2.0.1
------

## Fixes

* [#21](https://github.com/cleverage/ui-process-bundle/issues/21) Fix report.html.twig templating.


v2.0
------

## BC breaks

* [#4](https://github.com/cleverage/ui-process-bundle/issues/4) Update composer : "doctrine/*" using same versions of doctrine-process-bundle. 
  Remove "sensio/framework-extra-bundle" & "symfony/flex". Update require-dev using "process-bundle" standard. Reinstall "symfony/debug-pack". 
  "symfony/*" from ^5.4 to ^6.4|^7.1 => Update changes on code.
* [#2](https://github.com/cleverage/ui-process-bundle/issues/2) Routes must be prefixed with the bundle alias  => `cleverage_ui_process`
* [#2](https://github.com/cleverage/ui-process-bundle/issues/2) Update services according to Symfony best practices. Services should not use autowiring or autoconfiguration. Instead, all services should be defined explicitly.
  Services must be prefixed with the bundle alias instead of using fully qualified class names => `cleverage_ui_process`
* [#3](https://github.com/cleverage/ui-process-bundle/issues/3) Rename process-ui-bundle to ui-process-bundle, 
  cleverage:process-ui:xxx to cleverage:ui-process:xxx, clever_age_process_ui to cleverage_ui_process and ProcessUi*** to UiProcess***

### Changes

* [#1](https://github.com/cleverage/ui-process-bundle/issues/1) Add Makefile & .docker for local standalone usage
* [#1](https://github.com/cleverage/ui-process-bundle/issues/1) Add rector, phpstan & php-cs-fixer configurations & apply it. Remove phpcs configuration.
* [#11](https://github.com/cleverage/ui-process-bundle/issues/11) Restrict "Download log file" and "Show logs stored in database" buttons visibility


v1.0.6
------

### Fixes

* Update ProcessExecutionCrudController.php. Avoid fatal error if no permission to display row

v1.0.5
------

### Fixes

* [#1](https://github.com/cleverage/processuibundle/issues/1) fix fatal error

v1.0.4
------

### Changes

* Only logs errors to level >= INFO

v1.0.3
------

### Changes

* Add search fields to the ProcessExecution Crud

v1.0.2
------

### Fixes

* Fix setSearchFields on ProcessCrudController

v1.0.1
------

### Changes

* Php-cs-fixer & phpstan rules applying. Update README

v1.0.0
------

* Initial release

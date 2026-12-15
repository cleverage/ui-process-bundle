Users & security
================

Security configuration
----------------------

The bundle adds the following configuration to the `security` extension:

```yaml
security:
    providers:
        process_user_provider:
            entity:
                class: CleverAge\UiProcessBundle\Entity\UserInterface
                property: email
    firewalls:
        main:
            provider: process_user_provider
            custom_authenticator: [cleverage_ui_process.security.http_process_execution_authenticator]
            form_login:
                login_path: cleverage_ui_process_login
                check_path: cleverage_ui_process_login
                enable_csrf: true
            login_throttling: ~
            logout:
                path: cleverage_ui_process_logout
                target: cleverage_ui_process_login
                clear_site_data: '*'
                enable_csrf: true
```

This configuration is added **after** the application one, so it overrides it: the `provider`, `form_login` and `logout`
of your `main` firewall are replaced by the bundle ones (e.g. the `provider: users_in_memory` of the default Symfony
recipe), and the API token authenticator is added to it. So your application firewall must be named `main`, and it is
dedicated to the UI. To keep the control of your security configuration, disable it, see
[configuring the security in your application](#configuring-the-security-in-your-application).

The login form is protected by a CSRF token (token id `authenticate`, parameter `_csrf_token`): the Symfony CSRF
protection must be enabled (`framework.csrf_protection`, enabled by default when the session is; the forms and
actions of the UI pages require it too), otherwise the container fails to compile with a message explaining it. If
you override the login template, keep the `_csrf_token` field (the `csrf_token_intention` variable passed by
`LoginController`).

The logout is also protected by a CSRF token (token id `logout`, parameter `_csrf_token`): the logout link of the UI
menu carries it. To link to the logout from your own templates, use `logout_path()` (or `logout_url()`), which adds the
token, rather than `path('cleverage_ui_process_logout')`.

### Login throttling

The [login throttling](https://symfony.com/doc/current/security.html#limiting-login-attempts) limits the failed
attempts of the login form: by default 5 per minute for a username and an IP address, 25 for an IP address. Its
settings can still be changed in the `main` firewall of the application (e.g. `login_throttling: { max_attempts: 3 }`,
or a custom `limiter`): the empty `login_throttling` of the bundle keeps them. `login_throttling: false` disables it
(`login_throttling: ~` enables it with the default settings). Only a literal `false` is recognized: a parameter (e.g.
`'%throttle%'`) or an environment variable is not resolved when the bundle reads it.

It requires the Symfony rate limiter (`framework.rate_limiter`, enabled by default): when your application disables it,
the container cannot be compiled until the login throttling is disabled too.

The requests of the [HTTP API](06-http_api.md) are not counted (they are authenticated by a token, not by a password),
on every firewall with a login throttling: a failed login does not block the API, and an invalid token does not block
the login form.

With this configuration, the only required application configuration is a password
hasher for the `User` entity (the Symfony default configuration is enough):

```yaml
# config/packages/security.yaml
security:
    password_hashers:
        Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface: 'auto'
```

The UI pages are protected by `#[IsGranted]` attributes, no `access_control` rule is required.

### Configuring the security in your application

Set the `cleverage_ui_process.security.configure_firewall` option to `false` (it must be a literal boolean, not a
parameter nor an environment variable): the bundle no longer adds any `security` configuration, neither the user provider nor the
firewall. Configure them in your application, on the firewall and with the provider of your choice. The UI requires:

- a user provider of the users, by `email`: of the `CleverAge\UiProcessBundle\Entity\UserInterface` interface,
  resolved to the configured class of the users (the `User` entity of the bundle, or your entity overriding it, see
  [override the entities](10-entities.md)). A provider on `CleverAge\UiProcessBundle\Entity\User` (as in 3.x) only works
  as long as the users are not overridden: the class of the bundle is then rejected when the users are loaded;
- a firewall covering the UI routes, with a login form on the `cleverage_ui_process_login` route and the logout on the
  `cleverage_ui_process_logout` route;
- the `cleverage_ui_process.security.http_process_execution_authenticator` authenticator on the firewall covering the
  `cleverage_ui_process_http_execute` route, for the [HTTP API](06-http_api.md).

The UI requires the Symfony CSRF protection in any case (`framework.csrf_protection`, enabled by default when the
session is): the login form carries a CSRF token (token id `authenticate`), the forms and actions of its pages too.
Enable `enable_csrf` on the `form_login` of your firewall, as below, so that the token of the login form is checked,
and on its `logout`, so that the logout requires a token too.

For instance, with the same behaviour as the bundle configuration on a firewall dedicated to the UI:

```yaml
# config/packages/cleverage_ui_process.yaml
cleverage_ui_process:
    security:
        configure_firewall: false
```

```yaml
# config/packages/security.yaml
security:
    providers:
        process_user_provider:
            entity:
                class: CleverAge\UiProcessBundle\Entity\UserInterface
                property: email
    firewalls:
        process:
            pattern: ^/(process|http/process)
            provider: process_user_provider
            custom_authenticator: [cleverage_ui_process.security.http_process_execution_authenticator]
            form_login:
                login_path: cleverage_ui_process_login
                check_path: cleverage_ui_process_login
                enable_csrf: true
            login_throttling: ~
            logout:
                path: cleverage_ui_process_logout
                target: cleverage_ui_process_login
                clear_site_data: '*'
                enable_csrf: true
        main:
            # ... your application firewall
```

The `pattern` depends on the prefix of the [routes](#routes) (here the default ones).

Roles
-----

| Role         | Granted to                                                          | Access                                                                                                          |
|--------------|---------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------|
| `ROLE_USER`  | Every user (always added by `User::getRoles()`)                     | Dashboard, process list and launch, executions, logs, scheduler (restricted by process with the [permissions](#permissions-on-the-processes)). |
| `ROLE_ADMIN` | Users created with the console command, or selected in the UI form  | Everything above (every process, whatever the permissions), plus the "Users" menu (users list, creation, edition, deletion and API token generation). |

Without [permissions](#permissions-on-the-processes), every user sees all the executions and logs, with their context:
the context of a process (given in the launch form, the HTTP API, a schedule or the console) is stored in its execution
and added to each of its log records. Do not pass
secrets (passwords, tokens) in the context, and keep in mind that its values come from the UI users: see
[contextual values](https://github.com/cleverage/process-bundle/blob/main/docs/01-quick_start.md#contextual-values)
for the options in which they must not be used (e.g. a shell `commandline`).

The roles selectable in the user edit form are configured with `cleverage_ui_process.security.roles` (default
`['ROLE_ADMIN']`, see [bundle configuration](01-bundle_configuration.md#security)). Add your own roles there if your
application uses them, e.g. with a `role_hierarchy`, or in the [permissions](#permissions-on-the-processes).

Permissions on the processes
----------------------------

By default, every user (`ROLE_USER`) can see, launch and schedule every public process, and see the executions and
logs of all processes. The `cleverage_ui_process.security.permissions` rules restrict it by process code:

```yaml
# config/packages/cleverage_ui_process.yaml
cleverage_ui_process:
    security:
        roles: ['ROLE_ADMIN', 'ROLE_IMPORT', 'ROLE_IMPORT_RUN']
        permissions:
            - processes: ['import.*', 'export.products']
              view: ['ROLE_IMPORT']
              execute: ['ROLE_IMPORT_RUN']
              schedule: ['ROLE_IMPORT_RUN']
            - processes: ['maintenance.*']
              execute: []
              schedule: []
```

- `processes`: process codes, or patterns where `*` matches any characters (`import.*` matches `import.products`, not
  `import`). The **first** rule whose patterns match the code of a process applies; a process matching no rule is
  granted to every user.
- `view`: roles granted to see the process in the process list (`execute` lists it too), its executions (with their
  context, report and log file) and its logs.
- `execute`: roles granted to launch the process from the UI and with the [HTTP API](06-http_api.md), and to stop or
  mark as failed its executions (which also requires `view`: these actions are in the executions list).
- `schedule`: roles granted to create, edit or delete the [schedules](05-scheduler.md) of the process. A schedule runs
  its process: the roles of `execute` are required too.

An attribute omitted in a rule is granted to every user (`ROLE_USER`, given to every user by the `User` entity of the
bundle), an empty list (or `~`) to `ROLE_ADMIN` only: the second rule above lets every user see the `maintenance.*` processes
and their executions, only administrators run or schedule them. Restricting `view` alone does not restrict the other
attributes: with `{ processes: ['secret.*'], view: ['ROLE_SECRET'] }`, every user still sees the `secret.*` processes
in the process list (without their executions) and can launch and schedule them: give `execute` and `schedule` too.

One role of the list is enough. `ROLE_ADMIN` is always granted everything: an administrator can assign any role, to
their own user too, in the user edit form. The roles are checked by the access decision manager of Symfony: a
`role_hierarchy` of your application applies (e.g. `ROLE_IMPORT_MANAGER: [ROLE_IMPORT, ROLE_IMPORT_RUN]`). The roles
used in the rules are not added to `security.roles` by the bundle: add them there to assign them in the user edit form.

A process that the user cannot view or execute is not listed; its launch button is only displayed to the users granted
to execute it, its executions link and its last execution to the users granted to view it. Its executions, logs and
schedules are not listed (nor counted) for the other users, and its process is not offered in the filters of the logs
nor in the schedule form. A request on one of them answers `403`: the launch page, the HTTP API, the detail of an
execution or a log, the log file, the stop and mark as failed actions, the edition or deletion (also by batch) of a
schedule. The page to create a schedule answers `403` to a user who can schedule none of the public processes.

The permissions are checked by the `CleverAge\UiProcessBundle\Security\ProcessVoter` voter, on the `PROCESS_VIEW`,
`PROCESS_EXECUTE` and `PROCESS_SCHEDULE` attributes (constants `ProcessVoter::VIEW`, `EXECUTE` and `SCHEDULE`), whose
subject is a process code, or an execution, a log record or a schedule (the code of its process). Without subject
(`null`, e.g. the entity permission of EasyAdmin on the page to create a schedule), an attribute is granted when it is
granted on one of the public processes at least. Your application can add its own voter on these attributes, e.g. to
read the permissions from its database (it is also called without subject): with the default `affirmative`
[access decision strategy](https://symfony.com/doc/current/security/voters.html#changing-the-access-decision-strategy),
a permission is granted when one of the voters grants it. The scheduler checks `PROCESS_SCHEDULE` and
`PROCESS_EXECUTE`. In your templates: `is_granted('PROCESS_EXECUTE', 'import.products')`.

Limits:

- The permissions only apply to the process launched: a
  [`process_executor`](https://github.com/cleverage/process-bundle/blob/main/docs/reference/tasks/process_executor_task.md)
  or [`process_launcher`](https://github.com/cleverage/process-bundle/blob/main/docs/reference/tasks/process_launcher_task.md)
  task runs its sub-process whatever its rules. The logs of a sub-process run by `process_executor` are part of the
  execution of the parent process, viewed with its permission.
- A schedule keeps running after its user lost the permission to schedule its process: the scheduled executions have
  no user. Disable or delete the schedules of a process when you restrict it.
- The console (`cleverage:process:execute`) and the Messenger workers are not concerned.

Users
-----

Users are stored in the `process_user` table (`CleverAge\UiProcessBundle\Entity\User`, or the entity of your
application overriding it, see [override the entities](10-entities.md)):

| Field                   | Description                                                                                                  |
|-------------------------|--------------------------------------------------------------------------------------------------------------|
| `email`                 | Unique, used as login.                                                                                       |
| `password`              | Hashed password.                                                                                             |
| `firstname`, `lastname` | Optional.                                                                                                    |
| `roles`                 | Extra roles (`ROLE_USER` is implicit).                                                                       |
| `timezone`              | Optional: timezone used to display dates in the UI (defaults to the PHP default timezone).                  |
| `locale`                | Optional: locale of the UI for this user (the bundle ships `en` and `fr` translations).                     |
| `token`                 | Hashed API token, see [HTTP API](06-http_api.md#authentication).                                             |

The first user must be created with the [`cleverage:ui-process:user-create`](07-console_commands.md#cleverageui-processuser-create)
command. Then administrators can manage users from the "Users > User List" menu.

### API token

From the user edit page, the "Generate token" action creates a new random token for this user. The token is displayed
**once** in a flash message, and only its hash is stored: keep it in a secured area. Generating a new token replaces
the previous one. It is used to authenticate on the [HTTP API](06-http_api.md).

Routes
------

Routes are imported with `@CleverAgeUiProcessBundle/config/routes/*.yaml`, or
`@CleverAgeUiProcessBundle/config/routes/controllers.yaml` when the EasyAdmin routes are already imported, as done by the
Symfony Flex recipe (see [installation](../index.md#import-routes)).

| Route name                          | Path                             | Description                                                                                  |
|-------------------------------------|----------------------------------|----------------------------------------------------------------------------------------------|
| `cleverage_ui_process`              | `/process`                       | EasyAdmin dashboard, redirects to the executions list. CRUD pages are sub-routes of it.     |
| `cleverage_ui_process_login`        | `/process/login`                 | Login form.                                                                                  |
| `cleverage_ui_process_logout`       | `/process/logout`                | Logout.                                                                                      |
| `cleverage_ui_process_list`         | `/process/list`                  | List of public processes.                                                                    |
| `cleverage_ui_process_launch`       | `/process/launch?process=<code>` | Launch a process (confirmation, form or direct, see [launch modes](02-process_ui_options.md#launch-modes)). |
| `cleverage_ui_process_http_execute` | `/http/process/execute` (POST)   | [HTTP API](06-http_api.md).                                                                  |

The routes of the CRUD pages are generated by EasyAdmin from the dashboard route name:
`cleverage_ui_process_<crud>_<action>` (e.g. `cleverage_ui_process_process_execution_index`).

The former route names (`process`, `process_login`, `process_<crud>_<action>`...), deprecated aliases since 3.3, are
removed in 4.0 (see `UPGRADE.md`).

The EasyAdmin routes (the dashboard and its CRUD pages) are generated by the `easyadmin.routes` loader imported by
`config/routes/easyadmin.yaml`. This loader generates the routes of **every** dashboard, including the ones of your
application: a `prefix` set on the import of the bundle routes also applies to the dashboards of your application, and
`easyadmin.routes` must not be imported a second time.

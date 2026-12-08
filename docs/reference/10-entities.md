Override the entities
=====================

The entities of the bundle, `User`, `ProcessExecution`, `LogRecord` and `ProcessSchedule`
(`CleverAge\UiProcessBundle\Entity\*`), can be overridden by entities of your application extending them, e.g. to add
a field to the process executions. Without any configuration, nothing changes: the entities of the bundle are used.

How it works
------------

The entities of the bundle are mapped in XML (`config/doctrine/*.orm.xml` of the bundle) as [mapped
superclasses](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/inheritance-mapping.html#mapped-superclasses),
the only way for an application to extend an entity (see
[overriding entity mapping](https://symfony.com/doc/current/bundles/override.html#entities-entity-mapping)). The bundle
decorates the metadata driver of each entity manager:

- a class of the bundle that is not overridden is turned back into an entity, as before;
- an overridden class stays a mapped superclass, and its overriding entity uses its table: `process_user`,
  `process_execution`, `log_record` or `process_schedule`. The table, column and index names are those of the
  bundle (created by its migrations), whatever the naming strategy of your application; only your fields add columns.

The bundle creates the process executions, log records and users itself, queries them and displays them in the UI:
it uses the configured classes everywhere (EasyAdmin pages, Monolog handler, stop checker, purge of the logs, HTTP API,
scheduler, `cleverage:ui-process:user-create` command).

Override an entity
------------------

1. Declare an entity extending the entity of the bundle, mapped in your application (here with attributes, in
   `src/Entity`):

```php
// src/Entity/ProcessExecution.php
namespace App\Entity;

use CleverAge\UiProcessBundle\Entity\ProcessExecution as BaseProcessExecution;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ProcessExecution extends BaseProcessExecution
{
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $origin = null;
}
```

2. Configure it:

```yaml
# config/packages/cleverage_ui_process.yaml
cleverage_ui_process:
    entities:
        process_execution:
            class: App\Entity\ProcessExecution
```

3. Generate and run the migration of your fields: it only adds their columns to the table of the bundle.

```bash
bin/console doctrine:migrations:diff
# ALTER TABLE process_execution ADD origin VARCHAR(255) DEFAULT NULL
bin/console doctrine:migrations:migrate
```

| Key                          | Class of the bundle                                 | Table               |
|------------------------------|-----------------------------------------------------|---------------------|
| `entities.user`              | `CleverAge\UiProcessBundle\Entity\User`             | `process_user`      |
| `entities.process_execution` | `CleverAge\UiProcessBundle\Entity\ProcessExecution` | `process_execution` |
| `entities.log_record`        | `CleverAge\UiProcessBundle\Entity\LogRecord`        | `log_record`        |
| `entities.process_schedule`  | `CleverAge\UiProcessBundle\Entity\ProcessSchedule`  | `process_schedule`  |

Rules
-----

- The overriding class extends the class of the bundle, and is mapped as an entity in each entity manager mapping the
  entities of the bundle, along with them (see [entity manager of the process
  executions](04-process_executions_and_logs.md#entity-manager-of-the-process-executions)).
- The columns, join columns and indexes of the bundle cannot be changed: another table, a schema, an attribute override
  (`#[ORM\AttributeOverride]`) changing the mapping of a column, an association override changing the join columns,
  or an index or unique constraint named as one of the bundle (whatever the case) is rejected with an explicit message,
  also when declared by an intermediate mapped superclass of your application. `#[ORM\Table(name: 'process_execution')]`
  is allowed, and so are additional indexes on your columns, and an association override that only changes the inverse
  side or the fetch mode (see [bidirectional association](#bidirectional-association)).
- The bundle creates the instances itself (`new $class(...)` with the constructor arguments of the class of the
  bundle): the constructor of the overriding class must accept them, in the same order (it may accept wider types, or
  the configured class of an entity in place of the entity of the bundle, e.g. your process execution in the
  constructor of your log record), and must not require more arguments. Fill your fields otherwise: a default value,
  a [Doctrine listener](https://symfony.com/doc/current/doctrine/events.html) (e.g. `prePersist`), or the events of
  the bundle and of the ProcessBundle. These constructors are part of the API of the bundle.
- An entity of your application extending a class of the bundle must be its configured class: an entity extending it
  without being configured is rejected with a message naming the option to set.
- Do not use the class of the bundle once it is overridden: Doctrine would still load and persist it on the table of
  the overriding entity (`getRepository(ProcessExecution::class)`, a DQL query on it, `new ProcessExecution(...)`), so
  the bundle rejects an instance of the exact class of the bundle when it is persisted or loaded. Use your class, or the
  interface of the entity.
- The mapping of the classes of the bundle must not be changed by a `loadClassMetadata` listener of your application
  (e.g. adding a collation or a comment to each column): the overriding entity inherits the change, and it is
  rejected as an override of the columns of the bundle when the metadata are loaded. Skip the classes of the bundle
  (`CleverAge\UiProcessBundle\Entity\*`) in such a listener. This is not detected when the cache is warmed up.
- The validation constraints of the bundle (e.g. the process code of a schedule) are inherited.
- The fields you add are not displayed by the pages of the UI: override the CRUD controller of the bundle in your
  application to display them.

Checks
------

An inconsistent configuration fails when the container is built, never during a process execution (except for the
`loadClassMetadata` listeners, see the rules above):

- when the container is compiled: the class does not exist, does not extend the class of the bundle, is not
  instantiable (abstract, or without a public constructor), or its constructor does not accept the constructor
  arguments of the class of the bundle (more required arguments, or a type not accepting the one of the bundle, or the
  configured class of an entity);
- when the cache is warmed up (`cache:clear`, `cache:warmup`, and the automatic rebuild of the container in debug
  mode): the class is not mapped as an entity in an entity manager mapping the entities of the bundle, or is mapped in
  an entity manager without them, changes the table, a column, a join column or an index of the bundle, or an entity
  extends a class of the bundle without being configured. Only the metadata drivers are used: no database connection.

When the metadata cache of Doctrine is kept outside of the cache directory (e.g. a Redis pool), clear it after a change
of the `entities` option.

Bidirectional association
-------------------------

The `processExecution` association of the log records can be made bidirectional when both entities are overridden: an
association override setting its inverse side keeps the join column of the bundle.

```php
// src/Entity/LogRecord.php
#[ORM\Entity]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'processExecution', inversedBy: 'logRecords')])]
class LogRecord extends BaseLogRecord
{
}

// src/Entity/ProcessExecution.php
#[ORM\Entity]
class ProcessExecution extends BaseProcessExecution
{
    /** @var Collection<int, LogRecord> */
    #[ORM\OneToMany(targetEntity: LogRecord::class, mappedBy: 'processExecution')]
    public Collection $logRecords;
}
```

Interfaces
----------

Each entity has an interface, resolved to the configured class with the
[`resolve_target_entities`](https://symfony.com/doc/current/doctrine/resolve_target_entity.html) of Doctrine (added by
the bundle for all the entity managers, along with yours):

| Interface                                                    | Resolved to                        |
|--------------------------------------------------------------|------------------------------------|
| `CleverAge\UiProcessBundle\Entity\UserInterface`             | `entities.user.class`              |
| `CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface` | `entities.process_execution.class` |
| `CleverAge\UiProcessBundle\Entity\LogRecordInterface`        | `entities.log_record.class`        |
| `CleverAge\UiProcessBundle\Entity\ProcessScheduleInterface`  | `entities.process_schedule.class`  |

Use them in your code when it does not depend on the configured class: in an association
(`targetEntity: ProcessExecutionInterface::class`), a DQL query
(`FROM CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface e`) or a repository
(`$entityManager->getRepository(ProcessExecutionInterface::class)`). The `process_user_provider` user provider of the
bundle reads the users with `UserInterface`: with `security.configure_firewall: false`, a user provider of your
application on `CleverAge\UiProcessBundle\Entity\User` (as documented in 3.x) must use `UserInterface` (or your class)
once the users are overridden, as the class of the bundle is then rejected (see [users &
security](03-users_and_security.md#configuring-the-security-in-your-application)).

Using an application user that does not extend the `User` entity of the bundle (SSO, existing users) is not supported.

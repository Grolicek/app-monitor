# Architecture

## Flow

A `Source` turns a delivery into `IncomingEvent` objects. The `EventStore` saves them and updates the metric buckets. A `Detector` looks at an environment every minute and yields one `ProblemReport` per problem that is present. The `ProblemRecorder` turns reports into problems and fires domain events. Notifications and issues listen to those events. An `Exporter` prepares a summary that other monitoring systems read.

## Folders of the server

| Folder | Content |
|---|---|
| `app/Core` | Contracts, data objects, enums and the module registry, no integration code |
| `app/Modules/Ingest` | Sources, intake endpoints, event store, metric buckets, retention |
| `app/Modules/Problems` | Recorder, detectors, state changes, notifications and channels |
| `app/Modules/Checks` | Active checks run by the server |
| `app/Modules/Issues` | Issue trackers, issue rules and fix runners |
| `app/Modules/Export` | Exporters |
| `app/Modules/Account` | Sign in, setup, members, workspace access |
| `app/Modules/Live` | Signals that tell open pages what changed |
| `app/Modules/System` | Settings of the whole installation, administrators, system status, audit log |
| `app/Modules/SelfCheck` | Health addresses, findings about the monitor itself, outside heartbeat |
| `app/Http/Api` | Reading and settings endpoints of `docs/api.md` |

Each module has one service provider, its routes in a `routes.php` beside it and its schedule in that provider. Modules talk through `app/Core` contracts and the domain events in `app/Core/Events` only.

## Outside the server

| Folder | Content |
|---|---|
| `agent/` | The Rust agent, which forwards records and reads health reports |
| `packaging/updater` | The program that updates an installation from its host |
| `extensions/laravel` | The Composer package for Laravel applications |
| `extensions/node` | The npm package for Node services |

## Domain events

`ProblemOpened`, `ProblemWorsened`, `ProblemReopened`, `ProblemRepeated`, `ProblemResolved` and `ProblemAcknowledged` each carry the `Problem`. `ReleaseDeployed` carries the `Release`.

`EnvironmentChanged` carries the id of an environment and the part that changed. The intake fires it for data that is written without model events.

## Access to projects

`ResolveWorkspace` turns the active membership into an `Access`, which every controller can receive. It resolves the parameters of the route through it, so a hidden record answers 404 before a controller runs. Every list starts from `Access::projects()` or passes through `Access::within()`. `tests/Feature/Access/ForeignProjectTest.php` walks all routes and compares every answer with the one before the hidden project existed. A new route parameter fails it until it is assigned.

## Live pages

1. A change is committed. `ModelChanges` and `EnvironmentChanged` tell the `ChangeCollector` which environment or workspace it belongs to.
2. The collector lets each part of an environment speak at most once in a second for each role, and passes a signal to the `Hub`. The web role does it after its answer has left.
3. `MercureHub` publishes to the hub inside the web server, in process in the web role and over HTTP from the others. `NoHub` takes its place when `MONITOR_LIVE_HUB` is empty.
4. The browser reads the affected lists again through the normal API, so a signal needs no permissions of its own. Members who see every project share one topic of the workspace, and `Listeners` adds the own topic of each limited member who may see the project at that moment. It is one update with several topics for the hub. The signal holds only the id of the workspace, the id of the environment and the names of the parts.

A change within the second after a signal sends nothing. The browser therefore reads once at the signal and once more 1.2 seconds after the last one, which covers it. While live, the pages still ask every two minutes.

One tab holds the stream and passes the signals to the other tabs of the browser, because a browser opens only six connections to one server over HTTP/1.1. A new part needs a case in `ChangedPart` and its lists in `resources/js/lib/live.ts`.

A failing hub costs at most half a second and is then left alone for ten seconds. Measured in containers on one host:

| Measurement | Result |
|---|---|
| From sending an event to the signal in the stream | 45 ms |
| From a heartbeat to the changed row in a browser | 140 to 280 ms, up to 1.4 s when the signal is held back |
| Memory of 200 open streams | 13 MB |

## Updates

The parts are divided so that the web server never controls containers.

| Part | Task |
|---|---|
| `app/Modules/Updates` | Decides what is wanted, keeps the runs and shows them |
| `packaging/updater/monitor-updater` | Runs on the host, asks through a command in the web container and does the work |

The version has one source, the git tag. The release passes it to the build as `VERSION`, which sets `MONITOR_VERSION` and the labels of the image. `packaging/release.mjs` turns the section of `CHANGELOG.md` into `/app/release.json`, where the updater reads the notes.

### Rule for migrations

The version before has to work on the database of the version after it. The migrations run while the old version still serves, and a way back exchanges only the image. This rule keeps the data, and a release that breaks it can lose some.

- A release adds tables, nullable columns, columns with a default and indexes.
- A release stops using a column first. The release after it may remove the column.
- A rename is a new column, a copy and a removal one release later.
- A new constraint has to accept every row that the version before writes.
- A new job class or a changed constructor is a change of the same kind, because jobs of one version can meet the worker of the other.
- An index on a large table is created with `concurrently`, outside a transaction, and drops its own remains first.

A migration waits at most 10 seconds for a lock and tries six times, so a busy table is never blocked for long. `packaging/e2e/update.mjs` runs version 1 on the database of version 2.

## Adding a module

Implement one contract of `app/Core/Contracts` and register the class with `ModuleRegistry` in a service provider. A Composer package does the same from its own provider, so the core never changes.

## System settings

A `SystemSection` describes one page of settings with its rules and the configuration path behind each field. `ConvertsSettings` covers fields whose configuration has another shape, and `TestsSettings` adds a test. An extension registers its own section in the `ModuleRegistry` like every other module.

The saved values live encrypted in `system_settings`. They are laid over `config()` once at the start of a request, before every job of a worker and before every command, with one short query. Every other part of the server keeps reading `config()` and knows nothing about them. A server without that table, and one without a database, uses its own configuration.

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
| `app/Modules/SelfCheck` | Health addresses, findings about the monitor itself, outside heartbeat |
| `app/Http/Api` | Reading and settings endpoints of `docs/api.md` |

Each module has one service provider, its routes in a `routes.php` beside it and its schedule in that provider. Modules talk through `app/Core` contracts and the domain events in `app/Core/Events` only.

## Outside the server

| Folder | Content |
|---|---|
| `agent/` | The Rust agent, which forwards records and reads health reports |
| `extensions/laravel` | The Composer package for Laravel applications |
| `extensions/node` | The npm package for Node services |

## Domain events

`ProblemOpened`, `ProblemWorsened`, `ProblemReopened`, `ProblemRepeated`, `ProblemResolved` and `ProblemAcknowledged` each carry the `Problem`. `ReleaseDeployed` carries the `Release`.

## Adding a module

Implement one contract of `app/Core/Contracts` and register the class with `ModuleRegistry` in a service provider. A Composer package does the same from its own provider, so the core never changes.

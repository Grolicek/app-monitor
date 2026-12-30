# Plan

A self hosted product that monitors many Laravel applications and other services, explains what is broken, tells the right person and opens an issue in GitLab or GitHub. Nothing is built yet.

## Approach

The server is its own application. Detailed Laravel data comes from the official `laravel/nightwatch` package and agent, which are MIT licensed and can send to another address through `NIGHTWATCH_BASE_URL`. That setting is not documented by Laravel, so step 0 proves it first. When the proof fails, the Laravel extension collects through the events of the framework.

One small agent, written in Rust and shipped as a single file, runs beside the monitored services. It takes the records of the Laravel applications on a local socket, compresses them and sends them in batches. The same agent is the probe that reads health reports in the `application/health+json` format, including those that answer only on their own host. The official PHP agent works as well.

All data leaves the monitored network as outgoing HTTPS, and the server never reaches in.

## Problems

A raw event is short lived. A problem is one record that says "this job fails with this error in this environment". It has a stable fingerprint, a count, a severity, an owner and a state, which is open, acknowledged, muted or resolved. A resolved problem that returns is reopened and marked as a regression. Notifications and issues attach to problems, never to single events.

## Structure

A workspace holds projects, a project holds environments, and an environment holds services. Services can depend on each other. When a database fails, the services that need it appear beneath that one problem and send nothing on their own.

Every installation is complete and independent.

## Modules

The core knows these eight interfaces. Every integration is a class behind one of them.

| Interface | Job | First release | Later |
|---|---|---|---|
| Source | Turns incoming data into common events | Nightwatch agent, health report, heartbeat, simple JSON event | OpenTelemetry, Sentry SDK format |
| Check | Measures something on a timer | HTTP, certificate expiry, health report | TCP, DNS, database query |
| Detector | Decides that events mean a problem | The defaults below | Unusual change against last week |
| Channel | Delivers a notification | Mail, Nextcloud Talk, signed webhook | Teams, Slack, ntfy, SMS |
| IssueTracker | Creates, comments on and reopens issues | GitLab and GitHub | Jira |
| Exporter | Offers a summary to another monitoring system | Zabbix | Prometheus, OpenTelemetry |
| FixRunner | Proposes a code change | None | GitLab CI, GitHub Actions |
| EventStore | Saves and queries raw events | PostgreSQL | ClickHouse |

## Cost

| Part | Limit |
|---|---|
| Laravel request | under 1 ms added, and no wait on the network |
| Agent | under 15 MB of memory for a busy host |
| Intake | one bulk insert per 500 events |
| Charts and lists | read prepared buckets, never raw events |

## Laravel extension

- It configures the official Nightwatch package and agent.
- It sends the list of scheduled tasks, because events alone cannot reveal a task that never ran.
- It runs a heartbeat through the scheduler and every queue, so a hung worker shows up.
- It offers a `HealthCheck` interface for checks of the application itself.

## Zabbix export

Zabbix reads `/export/zabbix` once a minute. One HTTP agent item receives the whole summary, and dependent items split it into values.

- A background job writes the summary every 30 seconds, so a request never searches raw events.
- The project ships a Zabbix template, and discovery adds new services and queues.
- A service gives its status, open warnings and criticals, last contact and release.
- A queue gives its waiting jobs, oldest due job and failures in the last hour.
- An environment gives requests, server errors and the response time of the slowest 5%.
- Error texts, routes and users are never exported.
- Each export has its own read only token and a choice of projects, environments and groups of values.
- Where Zabbix cannot reach the server, the summary is pushed with the Zabbix sender protocol.
- One trigger is on by default. It fires when the summary stops updating for 5 minutes.

## Default limits

Every limit can be changed per project and environment.

| Situation | Warning | Critical |
|---|---|---|
| Service silent or unreachable | | 3 missed minutes |
| Health report | status warn for 5 minutes | status fail for 2 minutes |
| Queue does not move | oldest due job over 5 minutes | over 15 minutes |
| Job failed for good | first time | 10 times in an hour |
| Scheduled task | failed, or 5 minutes late | failed or missed 3 times in a row |
| Exception | new, or returned after being resolved | 50 times in 10 minutes |
| Server errors | 1% of requests, at least 10 | 5% of requests, at least 20 |
| Slow route | slowest 5% of requests over 2 seconds for 15 minutes | |
| Certificate | 21 days left | 7 days left |

## Notifications

- A critical problem in production is sent at once. Without an acknowledgement in 30 minutes it goes to a second person.
- Warnings collect into one summary each working morning. Problems outside production never leave the summary.
- One cause sends one message. The exception behind a failed job appears beneath the job, and server errors that known exceptions explain appear beneath the exception. Server errors without a known exception alert on their own.
- A problem notifies when it starts, gets worse and ends, with one reminder a day while it stays open.
- A deploy opens a quiet period of five minutes for availability alerts. Planned maintenance silences a service for a set time.
- A new project starts in observe mode, which shows what would be sent and sends nothing.

## Issues and fixes

- An exception or failed job in production creates an issue after it is seen three times. An outage only notifies.
- One problem has one issue. Repeats update a counter, a regression reopens it, and people close it.
- A project gets at most five new issues per hour. Beyond that, one notification names the flood.
- The issue holds the error, stack trace, release, times, count and a link. It holds no request body and no personal data.
- A fix is proposed only when a person asks for it. It opens as a draft and is never merged automatically. The job treats the error text as untrusted, has no production access and writes only to its own branch.

## Decisions

| Question | Choice |
|---|---|
| Technology | Laravel 13, PHP 8.5, Vue 3 with TypeScript, PostgreSQL |
| Shape | One application with strict modules and one container image |
| Queue and cache | PostgreSQL, with Redis optional |
| Workspaces | In the data model from the first migration |
| Monitoring the monitor | Zabbix, a second installation or an outside heartbeat service |
| Captured by default | Requests, jobs, schedules and exceptions |
| Off by default | Queries and cache events |
| Retention | Raw events 14 days, hourly totals 13 months, problems without limit |
| Private data | Removed in the application and again at intake |
| Server unreachable | Applications continue, sending has a limit of half a second and lost events are accepted |
| Access | Local accounts with a second factor, and OpenID Connect |
| Roles | Owner, member and viewer |
| Restarting services | Never done by the monitor |
| Languages | English and Slovak |

## Build order

| Step | Contains | Finished when |
|---|---|---|
| 0. Proof | Two endpoints that accept the official agent | A failed job and an exception of a throwaway application arrive complete |
| 1. Useful | Projects, probe, health reports, heartbeats, problems, mail and Talk | Stopping a worker causes one alert and starting it causes one recovery |
| 2. Laravel detail | Extension, jobs, schedules, exceptions, requests, releases | A missed task and a failing job are both found |
| 3. Issues and Zabbix | GitLab, GitHub, regressions, flood limit, export and template | One hundred repeats create one issue, and Zabbix discovers a new queue |
| 4. Product | Setup command, workspaces screen, paired installations, module guide | A second installation runs from the written guide alone |
| 5. Beyond | OpenTelemetry, more channels, proposed fixes | An application on another platform reports errors through a standard library |

## Risks

- Laravel can change the agent. One adapter holds everything specific to it, the extension pins tested versions, and CI runs each new version before it is adopted.
- Too many alerts make people ignore all of them. Observe mode and grouping keep the number low.
- Matching every feature of Nightwatch has no end. Traces, session replay and log search stay out until a real need appears.

## Repository rules

The history becomes public together with the code. No commit contains a company name, an internal address, a secret or data of a real installation.

# API contract

The browser uses `/api/v1` with the session cookie and the `X-XSRF-TOKEN` header. Every answer is JSON, every time is ISO 8601 in UTC, and every duration is in milliseconds unless its name says otherwise. A single record is wrapped in `data`. A list is `{ "data": [], "meta": { "nextCursor": null } }`. Keys are camelCase. Validation errors use the Laravel shape with status 422. A missing sign in answers 401 and a missing role 403.

`{workspace}` is a slug. `{environment}`, `{problem}` and other records are ids and must belong to a workspace of the signed in person, otherwise the answer is 404.

Roles: a viewer reads, a member also acts on problems, an owner also changes settings.

## Session

| Method and path | Body or query | Answer |
|---|---|---|
| `GET /api/v1/session` | | `{product: {name, slug}, user: User or null, workspaces: [{id, slug, name, role}], oidc: {enabled, label}, setupRequired: bool}`, open to guests |
| `POST /login` | `email, password, remember` | `{two_factor: bool}` from Fortify |
| `POST /two-factor-challenge` | `code` or `recovery_code` | 204 |
| `POST /logout` | | 204 |
| `POST /api/v1/setup` | `workspaceName, name, email, password, password_confirmation` | first owner, works only while no user exists |
| `GET /auth/oidc/redirect` | | browser redirect |

`User` is `{id, name, email, locale, twoFactorEnabled}`. Fortify also serves `/user/two-factor-authentication`, `/user/two-factor-qr-code`, `/user/two-factor-recovery-codes`, `/user/confirmed-two-factor-authentication`, `/user/confirm-password`, `/user/password` and `/user/profile-information`.

## Reading

All paths below start with `/api/v1/workspaces/{workspace}`.

| Path | Query | Answer |
|---|---|---|
| `GET /overview` | | `Overview` |
| `GET /problems` | `state` (`unresolved` by default, or a state, or `all`), `severity`, `kind`, `project`, `environment`, `owner` (`me` or id), `search`, `cursor` | list of `ProblemSummary`, with `meta.counts: {unresolved, critical, warning, mine}` |
| `GET /problems/{problem}` | | `ProblemDetail` |
| `GET /problems/{problem}/events` | `cursor` | list of `EventSummary` |
| `GET /projects` | | list of `Project` |
| `GET /projects/{project-slug}` | | `Project` |
| `GET /environments/{environment}` | | `EnvironmentDetail` |
| `GET /environments/{environment}/metrics` | `type` (`request`, `job_attempt`, `scheduled_task`), `range` (`1h`, `24h`, `7d`, `30d`), `group` optional | `MetricSeries` |
| `GET /environments/{environment}/groups` | `type`, `range`, `sort` (`count`, `failures`, `p95`), `search`, `cursor` | list of `GroupSummary`, used for routes and jobs |
| `GET /environments/{environment}/queues` | | list of `Queue` |
| `GET /environments/{environment}/tasks` | | list of `ScheduledTask` |
| `GET /environments/{environment}/events` | `type`, `group`, `status`, `cursor` | list of `EventSummary` |
| `GET /events/{event}` | | `EventSummary` with `payload` and `related: [EventSummary]` of the same trace |

```ts
type Status = 'ok' | 'warning' | 'critical' | 'silent' | 'unknown'
type Severity = 'warning' | 'critical'
type ProblemState = 'open' | 'acknowledged' | 'muted' | 'resolved'

interface Place { projectSlug: string; projectName: string; environmentId: number; environmentName: string; isProduction: boolean }

interface Overview {
  status: Status
  counts: { critical: number; warning: number; environments: number; services: number; silentServices: number }
  problems: ProblemSummary[]                 // the ten most urgent unresolved ones
  environments: EnvironmentSummary[]         // worst status first
  releases: { version: string; place: Place; deployedAt: string }[]   // newest five
}

interface EnvironmentSummary extends Place {
  status: Status
  lastEventAt: string | null
  release: string | null
  openProblems: { critical: number; warning: number }
  services: { id: number; name: string; status: Status }[]
  activity: number[]                         // requests plus jobs per hour, last 24 hours, oldest first
  failures: number[]                         // failures per hour, same slots
  requestsPerMinute: number | null
  errorPercent: number | null
  p95: number | null
}

interface ProblemSummary {
  id: number; title: string; kind: string; severity: Severity; state: ProblemState
  occurrences: number; regressions: number; firstSeenAt: string; lastSeenAt: string; openedAt: string
  place: Place; service: { id: number; name: string } | null
  owner: { id: number; name: string } | null
  issue: { url: string; externalId: string; isOpen: boolean } | null
  affected: number                           // child problems hidden beneath this one
}

interface ProblemDetail extends ProblemSummary {
  release: string | null; mutedUntil: string | null; resolvedAt: string | null
  context: {
    message?: string; exceptionClass?: string; file?: string; line?: number
    trace?: { file: string; source: string; code: Record<string, string> | null; isApplication: boolean }[]
    facts?: { label: string; value: string }[]
  }
  histogram: { startsAt: string; count: number }[]   // 48 hourly slots
  children: ProblemSummary[]
  parent: ProblemSummary | null
  activities: { id: number; type: string; user: { id: number; name: string } | null; data: Record<string, unknown>; createdAt: string }[]
  can: { act: boolean; createIssue: boolean; proposeFix: boolean }
}

interface Project { id: number; slug: string; name: string; platform: string; observeOnly: boolean; environments: EnvironmentSummary[] }

interface EnvironmentDetail extends EnvironmentSummary {
  tokenHint: string; quietUntil: string | null; limits: Record<string, number>; defaultLimits: Record<string, number>
  serviceList: Service[]
}

interface Service {
  id: number; name: string; slug: string; kind: string; status: Status; statusSince: string | null; lastSeenAt: string | null
  expectedEverySeconds: number | null; release: string | null; quietUntil: string | null; dependsOn: number[]
  health: { name: string; status: Status; value: string | null; output: string | null }[]
}

interface MetricSeries {
  resolutionSeconds: number
  points: { startsAt: string; count: number; failures: number; averageMs: number | null; p95: number | null }[]
  totals: { count: number; failures: number; averageMs: number | null; p95: number | null }
}

interface GroupSummary { groupHash: string; name: string; count: number; failures: number; averageMs: number | null; p95: number | null; lastSeenAt: string }
interface Queue { id: number; connection: string; name: string; status: Status; waiting: number; delayed: number; reserved: number; oldestDueSeconds: number; failuresLastHour: number; measuredAt: string | null; samples: { measuredAt: string; waiting: number }[] }
interface ScheduledTask { id: number; groupHash: string; name: string; cron: string; timezone: string; status: Status; lastStatus: string | null; lastRunAt: string | null; lastDurationMs: number | null; nextDueAt: string | null; consecutiveFailures: number }
interface EventSummary { id: number; type: string; name: string; status: string | null; statusCode: number | null; durationMs: number | null; occurredAt: string; host: string | null; release: string | null; traceId: string | null }
```

## Acting on a problem

| Method and path | Body |
|---|---|
| `POST /problems/{problem}/acknowledge` | |
| `POST /problems/{problem}/mute` | `minutes` or `null` until it is unmuted |
| `POST /problems/{problem}/unmute` | |
| `POST /problems/{problem}/resolve` | |
| `POST /problems/{problem}/reopen` | |
| `POST /problems/{problem}/assign` | `userId` or `null` |
| `POST /problems/{problem}/comment` | `text` |
| `POST /problems/{problem}/issue` | |
| `POST /problems/{problem}/fix` | |

Each answers with the fresh `ProblemDetail`.

## Settings

| Path | Methods | Record |
|---|---|---|
| `/projects` and `/projects/{project-slug}` | POST, PATCH, DELETE | `name, platform, observeOnly` |
| `/projects/{project-slug}/environments` | POST | `name, isProduction`, answers with `token` once |
| `/environments/{environment}` | PATCH, DELETE | `name, isProduction, limits` |
| `/environments/{environment}/token` | POST | answers with a new `token` once |
| `/environments/{environment}/quiet` | POST | `minutes`, 0 ends it |
| `/services/{service}` | PATCH, DELETE | `name, expectedEverySeconds, dependsOn` |
| `/environments/{environment}/checks` | GET, POST | `{id, type, name, config, serviceId, intervalSeconds, isEnabled, lastStatus, lastSummary, lastRunAt}` |
| `/checks/{check}` | PATCH, DELETE | same |
| `/channels` and `/channels/{channel}` | GET, POST, PATCH, DELETE | `{id, type, name, config, minimumSeverity, projectIds, isEscalation, isEnabled, lastDeliveredAt, lastError}`, secrets in `config` read as `null` and stay unchanged when sent as `null` |
| `/channels/{channel}/test` | POST | sends a test message, 204 or 422 with the reason |
| `/projects/{project-slug}/issue-connection` | GET, PUT, DELETE | `{type, config, isEnabled, lastError}` |
| `/exports` and `/exports/{export}` | GET, POST, PATCH, DELETE | `{id, type, name, config, tokenHint, isEnabled, summarizedAt, lastReadAt}`, POST answers with `token` once |
| `/exports/{export}/token` | POST | a new `token` once |
| `/members` and `/members/{membership}` | GET, POST, PATCH, DELETE | `{id, user: {id, name, email}, role}`, POST takes `name, email, role` and answers with `inviteUrl` |
| `/settings` | GET, PATCH | `{name, locale, timezone, digestTime}` |
| `/modules` | GET | `{channels: ModuleForm[], checks: ModuleForm[], issueTrackers: ModuleForm[], exporters: ModuleForm[]}` |

`ModuleForm` is `{key, fields: [{name, type: 'text' | 'secret' | 'url' | 'email_list' | 'number' | 'boolean' | 'select' | 'project_list', required, options?, default?}]}`. The interface translates labels from the module key and field name.

## Machines

These paths use `Authorization: Bearer` with an environment token.

| Method and path | Body |
|---|---|
| `POST /api/agent-auth` | `{}`, answers `{token, expires_in, refresh_in, ingest_url}` for the official Laravel agent |
| `POST /api/ingest/nightwatch` | gzip JSON `{records: []}` with the session token of the previous row |
| `POST /api/deployments` | `{timestamp, deploy, ref, name, url}` |
| `POST /api/v1/ingest/events` | `{events: [{type, name, group?, status?, statusCode?, durationMs?, occurredAt?, release?, traceId?, host?, exception?: {class, message, file, line, trace}, attributes?}]}` |
| `POST /api/v1/ingest/heartbeat` | `{service, kind?, expectedEverySeconds?, release?, status?, summary?}` |
| `POST /api/v1/ingest/health` | `{service, kind?, httpStatus, report}` with an `application/health+json` report, or `report: null` and `error` when the service did not answer |
| `POST /api/v1/ingest/queues` | `{measuredAt, queues: [{connection, name, waiting, delayed, reserved, oldestDueSeconds}], heartbeats: [{connection, name, at}]}` |
| `POST /api/v1/ingest/schedule` | `{tasks: [{name, cron, timezone, repeatSeconds}]}`, the complete list of the application |
| `GET /export/zabbix` | none, with the token of an export |

A body may be sent with `Content-Encoding: gzip`. Accepted data answers 202. Limits answer 413 or 429 with `Retry-After`.

### Records of the Laravel extension

The extension writes to the same local socket as the official package, so an application has one connection and one intake path. `POST /api/ingest/nightwatch` therefore accepts these record types beside the official ones. The fields after `t` match the body of the endpoint named in the table.

| `t` | Same body as |
|---|---|
| `monitor-event` | one entry of `/ingest/events` |
| `monitor-heartbeat` | `/ingest/heartbeat` |
| `monitor-queues` | `/ingest/queues` |
| `monitor-schedule` | `/ingest/schedule` |

### Local socket

The local agent listens on `127.0.0.1:2407`. One message is `<length>:v1:<token hash>:<json array of records>`, where the length covers everything after the first colon and the token hash is the first seven characters of the xxh128 hash of the environment token. The agent answers `2:OK`. The message `PING` in place of the JSON array is a liveness test.

# API contract

The browser uses `/api/v1` with the session cookie and the `X-XSRF-TOKEN` header. Every answer is JSON, every time is ISO 8601 in UTC, and every duration is in milliseconds unless its name says otherwise. A single record is wrapped in `data`. A list is `{ "data": [], "meta": { "nextCursor": null } }`. Keys are camelCase. Validation errors use the Laravel shape with status 422. A missing sign in answers 401 and a missing role 403.

`{workspace}` is a slug. `{environment}`, `{problem}` and other records are ids and must belong to a workspace of the signed in person, otherwise the answer is 404.

A member sees every project of a workspace or only the chosen ones. An owner always sees all of them. Everything that belongs to a hidden project is absent from lists, counts, searches and live signals, and its records answer 404 like unknown ones. A blocked member keeps the role and the projects for later, and until then the workspace answers 404.

The text of an error is in the language of the signed in person, or in the one of the `Accept-Language` header for a guest. It names a field with the label of its form. Answers for machines are English.

Roles: a viewer reads, a member also acts on problems, an owner also changes settings.

## Session

| Method and path | Body or query | Answer |
|---|---|---|
| `GET /api/v1/session` | | `{product: {name, slug}, user: User or null, workspaces: [{id, slug, name, role}], oidc: {enabled, label, passwordUrl}, signIn: {password: bool, directory: {enabled, label, passwordUrl}, usesUsername: bool}, mailEnabled: bool, setupRequired: bool, isSetupOpen: bool, repository: string or null}`, open to guests. `isSetupOpen` is true for an administrator until the guided setup ends |
| `POST /login` | `email, password, remember`, where `email` holds an address or the user name of the directory | `{two_factor: bool}` from Fortify |
| `POST /two-factor-challenge` | `code` or `recovery_code` | 204 |
| `POST /logout` | | 204 |
| `GET /api/v1/setup` | | `{isRequired, needsCode, isCodeReady, command}`, open to guests. `command` prints a link with the code on the host |
| `POST /api/v1/setup/code` | `code` | 204 and the session may set up the server, 422 for a wrong or missing code, 404 once a user exists |
| `POST /api/v1/setup` | `workspaceName, name, email, password, password_confirmation, timezone?` | first administrator, 403 with the code `setup_code_required` before the code was entered, 404 once a user exists |
| `GET /api/v1/address-proof/{nonce}` | | `{proof}`, which only this installation can compute. The test of the address uses it |
| `GET /auth/oidc/redirect` | `next` optional, a path of this server | browser redirect |

`User` is `{id, name, email, isEmailConfirmed, pendingEmail, locale, twoFactorEnabled, isAdministrator, source, mustEnableTwoFactor}`. `source` is `local`, `directory` or `sso` and decides how the person signs in. While `mustEnableTwoFactor` is true, every path of a workspace and of the system answers 403 with `{message, code: "two_factor_required"}`. It stays false for `sso`, because the provider asks for the second factor. `signIn.password` tells whether everybody may use a password of this server. Administrators may in any case.

 Fortify also serves `/user/two-factor-authentication`, `/user/two-factor-qr-code`, `/user/two-factor-recovery-codes`, `/user/confirmed-two-factor-authentication`, `/user/confirm-password`, `/user/password` and `/user/profile-information`.

| Method and path | Body or query | Answer |
|---|---|---|
| `PUT /user/profile-information` | `name, email, locale`, and `current_password` when the email changes | 200, a new address waits in `pendingEmail` until it is confirmed, 422 while the server cannot send mail |
| `POST /api/v1/email-confirmation` | query `address, expires, signature` | 204, signed in only, 403 when the link is wrong or expired, 410 when it was used, replaced or belongs to a different account |
| `POST /api/v1/email-confirmation/mail` | | 204, sends the link for the waiting or the unconfirmed address again |
| `DELETE /api/v1/email-confirmation` | | 204, cancels the waiting change |
| `PUT /user/password` | `current_password, password, password_confirmation` | 200 |
| `GET /api/v1/account/sessions` | | list of `AccountSession`, the places where the person is signed in |
| `DELETE /api/v1/account/sessions` | | 204, ends all others |
| `DELETE /api/v1/account/sessions/{id}` | | 204, ends one, and the present one signs out |
| `POST /forgot-password` | `email` | 200 with the same answer for an unknown address |
| `POST /reset-password` | `token, email, password, password_confirmation` | 200, the mail links to the page `/reset-password/{token}?email=` |
| `GET /api/v1/invitations/{membership}` | `expires, mailed, signature` | `{data: {workspaceName, name, email, source, hasAccount, expiresAt}}`, open to guests, 403 when the link is wrong or expired, 410 when it was used |
| `POST /api/v1/invitations/{membership}` | query `expires, mailed, signature`, body `name, password, password_confirmation` without an account and no body with one | 204, sets the password and signs a new person in. A new person with the source `sso` receives 403 here and accepts by signing in through the provider. A person with an account has to be signed in to it, otherwise 401 or 403 |

The invitation link opens the page `/invitations/{membership}?expires=&mailed=&signature=`, which passes the values on in this order. `mailed` is present only in a link that left by mail, and it confirms the address of the person who uses it.

A new address of an account counts after a press on the page `/confirm-email?address=&expires=&signature=`, which opens from a mail to the new address and works for 24 hours. The present address stays active until then and receives a message about the request and about the change. A new password cancels a waiting change. A sign in through OpenID Connect that fails returns to `/login?error=` with `oidc_failed`, `oidc_unverified_email`, `oidc_unverified_account` or `oidc_unknown_member`. The first sign in links only to an account whose address is confirmed, or to an invited person without an account. An account with the source `sso` needs no confirmed address, because no password opens it. A person of the directory or of `sso` changes the language here, and a different name, address or password answers 422. The two factor paths answer 423 until the password was confirmed through `/user/confirm-password`.

## Live signals

`POST /api/v1/live` answers `{data: {url, renewAfterSeconds}}` and sets the cookie `monitor_live`, or `{data: null}` when this server has no hub or the person has no workspace. The cookie opens the stream at `url` for 180 seconds, for what the person may see only. Ask again after `renewAfterSeconds` and open a new stream before closing the present one.

Each message of the stream is `{workspace, environment, parts}`. `workspace` is an id, `environment` is an id or null, and `parts` lists what changed: `problems`, `traffic`, `queues`, `services`, `checks`, `schedule`, `releases` or `settings`. Read the changed lists through the paths below.

A limited member receives signals of the chosen projects and of the workspace itself. A change of the projects, a block and a removal of a limited member count from the next signal on. Whoever saw every project before the change keeps receiving signals until the ticket ends, which takes 180 seconds at most. A signal never holds a name or a text, and the API refuses the old access at once.

## Reading

All paths below start with `/api/v1/workspaces/{workspace}`.

| Path | Query | Answer |
|---|---|---|
| `GET /overview` | | `Overview` |
| `GET /health` | | owners only, `{findings: [{key, since}]}` about the monitor itself, the most serious first |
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
| `GET /members` | | list of `Member` |
| `GET /notifications/mine` | | `MyNotifications` |
| `GET /events/{event}` | | `EventSummary` with `payload` and `related: [EventSummary]` of the same trace |

Unresolved means open or acknowledged. A muted problem counts nowhere, neither in `meta.counts` nor in `counts`, `problems` and `openProblems` of the overview, and it does not change the status of its environment. The filter `state=muted` finds it. The service keeps its own status.

The `key` of a finding is `scheduler` when the scheduler has not run for 3 minutes, `queue` when a due job waits longer than 5 minutes, `debug` when debug mode is on in production, `mail_certificate` when the certificate that signs in for mail ends within 21 days or cannot be read, and `channel` when the workspace has no active channel and nobody receives personal mail.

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
  activityStartsAt: string                   // start of the first slot, a full hour in UTC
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
  releases: { version: string; deployedAt: string }[]   // of this environment within the range, oldest first
}

interface GroupSummary { groupHash: string; name: string; count: number; failures: number; averageMs: number | null; p95: number | null; lastSeenAt: string }
interface Queue { id: number; connection: string; name: string; status: Status; waiting: number; delayed: number; reserved: number; oldestDueSeconds: number; failuresLastHour: number; measuredAt: string | null; samples: { measuredAt: string; waiting: number }[] }
interface ScheduledTask { id: number; groupHash: string; name: string; cron: string; timezone: string; status: Status; lastStatus: string | null; lastRunAt: string | null; lastDurationMs: number | null; runningSince: string | null; nextDueAt: string | null; consecutiveFailures: number }
interface NotificationSettings { isEnabled: boolean; minimumSeverity: Severity; projectIds: number[] | null }   // null means every project the person sees
interface MyNotifications extends NotificationSettings { email: string; isMailReady: boolean }   // whether this server can send mail
interface AccountSession { id: string; ip: string | null; browser: string | null; system: string | null; lastActiveAt: string; isCurrent: boolean }   // the id is no real session id
interface Member {
  id: number; user: { id: number; name: string; email: string }; role: 'owner' | 'member' | 'viewer'
  source: 'local' | 'directory' | 'sso'; isAdministrator: boolean
  isPending: boolean; isBlocked: boolean
  projectIds: number[] | null                // null means every project, always null for owners
  hasTwoFactor: boolean; lastSeenAt: string | null; invitedAt: string | null
  notifications: NotificationSettings
}
interface MemberDetail extends Member {
  account: {
    username: string | null; locale: string; isEmailConfirmed: boolean; createdAt: string; directorySyncedAt: string | null
    isSsoLinked: boolean; workspaces: string[] | null   // names, for administrators only
  }
  sessions: AccountSession[]                 // empty for a reader who may not manage the account
  can: { manageAccount: boolean; changeSource: boolean; setAdministrator: boolean; remove: boolean }
  isLastLocalAdministrator: boolean
  sources: ('local' | 'directory' | 'sso')[] // the ones that work at the moment, and the present one
}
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

Each answers with the fresh `ProblemDetail`. A problem goes only to an active member who sees its project, otherwise the answer is 422 on `userId`.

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
| `/projects/{project-slug}/issue-connection` | GET, PUT, DELETE | `{type, config, isEnabled, lastError}`. A new type, address or project unlinks the existing issues, and an activity `issue_unlinked` with `externalId` and `url` keeps each link |
| `/exports` and `/exports/{export}` | GET, POST, PATCH, DELETE | `{id, type, name, config, tokenHint, isEnabled, summarizedAt, lastReadAt}`, POST answers with `token` once |
| `/exports/{export}/token` | POST | a new `token` once |
| `/members` and `/members/{membership}` | GET, POST, PATCH, DELETE | `Member`, see below. POST takes `name, email, role` and optionally `projectIds, notifications`, and answers with `isMailed` and `inviteUrl`. The server mails the link and `inviteUrl` is `null`. Only a server without mail shows the link, except while a person without an account has an invitation of another workspace. A pending member has no access, and POST for one sends or shows a fresh link |
| `/notifications/mine` | GET, PATCH | `isEnabled, minimumSeverity, projectIds`, open to every role, answers with `MyNotifications` |
| `/settings` | GET, PATCH | `{name, locale, timezone, digestTime}` |
| `/modules` | GET | `{channels: ModuleForm[], checks: ModuleForm[], issueTrackers: ModuleForm[], exporters: ModuleForm[]}` |

Channels, exports and issue connections are readable by owners only.

### Members

- PATCH takes any of `role`, `projectIds`, `isBlocked` and `notifications`. A missing key leaves its part as it is.
- `projectIds` is `null` for every project or a list, and an empty list means no project. An unknown project answers 422 on `projectIds`. An owner has no list, so the role owner clears it.
- A repeated POST for a pending member without `projectIds` keeps the stored list. A blocked person answers 422 on `email`.
- When a member loses a project or is blocked, the problems assigned to them there become free.
- The last active owner cannot be blocked, demoted or removed. Pending and blocked owners do not count.
- `lastSeenAt` is exact to five minutes.
- Only owners read the complete record. For others `isBlocked`, `hasTwoFactor` and `isAdministrator` are `false`, `source` is `local`, `projectIds`, `lastSeenAt` and `invitedAt` are `null`, `notifications` holds the defaults except in the own row, and blocked people are missing.

### Accounts of members

All paths are open to owners only.

| Method and path | Body or query | Answer |
|---|---|---|
| `GET /members/{membership}` | | `MemberDetail` |
| `PATCH /members/{membership}/account` | any of `name, email, source, username, isAdministrator` | `MemberDetail` with `resetUrl` and `isMailed` |
| `POST /members/{membership}/account/password-link` | | `{isMailed, url}`, where `url` is `null` when the link was mailed |
| `DELETE /members/{membership}/account/two-factor` | | 204 |
| `DELETE /members/{membership}/account/sessions` | | 204, ends all places |
| `DELETE /members/{membership}/account/sessions/{id}` | | 204, ends one |
| `GET /directory/people` | `search` with at least 2 characters | list of up to 20 `{username, name, email, isMember}`, 422 on `search` when the directory is off or silent |

- An owner manages an account that belongs only to this workspace. Administrators manage every account except the own one, which has the profile. An account that another workspace shares, an administrator and a person who has not accepted the invitation with an existing account answer 403.
- The source of the own account may be changed here, and the present place stays signed in.
- The source `directory` needs a `username` that exists in the directory. Name and address follow the directory from then on. The sources `local` and `sso` drop the connection to it.
- The source `local` mails a link for a new password. Only a server without mail returns it once as `resetUrl`. A link that passed through the hands of an owner does not confirm the address.
- A new source ends every place where the person is signed in. A block and a removal do the same when the person has no other workspace and is no administrator. A new password ends all other places.
- A new address is unconfirmed, and the present one receives a message.
- Only administrators change `isAdministrator`, otherwise the answer is 403. The last active one stays. The last one with a password of this server also keeps the right, the source and the access, and every attempt answers 422.
- `POST /members` also takes `source`, and `username` for a person of the directory. This person is active at once, needs no `name` and `email`, and the answer has no link. An unknown user name, or an address that belongs to a different account, answers 422 on `username`.

`docs/directory.md` explains the rules of the directory.

### Personal mail

Every member can receive mail about problems beside the channels. It is off by default and follows the rules of a mail channel. A critical problem in production arrives at once with its end and a daily reminder. Everything else waits for the daily summary. Observed projects and the demo send nothing, and an escalation goes to channels only.

- The mail goes to the confirmed address of the person, in the language of the person.
- The access counts at the moment of sending, so a blocked person or a lost project receives nothing, even when the message was already planned.
- `projectIds` accepts only projects that the person sees, otherwise 422 on `projectIds`, or on `notifications.projectIds` in the member calls. Lost projects leave the list, and an empty list turns the mail off.
- When a mail channel sends the same message to the same address, the person receives it once. When that channel fails for good, the person receives the own mail.

A stored secret belongs to its address. When a field with `isAddress` changes, a secret sent as `null` answers 422 and has to be entered again.

A deleted project or environment disappears at once and its token stops working. A queued job deletes the data afterwards.

The demo workspace is never evaluated and sends nothing. A test message, a new issue and a proposed fix answer 422 there.

`ModuleForm` is `{key, fields: [{name, type: 'text' | 'secret' | 'url' | 'email_list' | 'number' | 'boolean' | 'select' | 'project_list' | 'environment_list', required, options?, default?, isAddress?, sentTo?}]}`. A section of the system also uses the types `text_list`, `group_role_list`, `time` and `day_list`, and `sentTo` names the addresses that receive a secret. The interface translates labels from the module key and field name.

## System

These paths start with `/api/v1/system` and are open to administrators only. Everybody else receives 403.

| Method and path | Body or query | Answer |
|---|---|---|
| `GET /settings` | | list of `{section, isChanged, updatedAt, updatedBy: {id, name} or null}` |
| `GET /settings/{section}` | | `SystemSection` |
| `PUT /settings/{section}` | the values of the section | `SystemSection` |
| `DELETE /settings/{section}` | | `SystemSection` with the values of the server |
| `POST /settings/{section}/test` | `{values, input}` | `{isOk, message, details: [{label, value}]}` for `general`, `mail`, `directory` and `sso`, 404 for the others |
| `GET /setup` | | `SetupReport` |
| `PATCH /setup/{step}` | `state` of `skipped` or `open` | `SetupReport`, 422 for a step that is required |
| `GET /setup/{step}/check` | | `{key, status, message}` of a check that runs now |
| `GET /setup/suggestions` | `step, origin, timezone` | `{section: {field: {value, from}}}`, all steps without `step`. `from` is `host`, `request`, `browser`, `dns`, `address`, `directory` or `setup` |
| `POST /setup/finish` | | `SetupReport`, 422 while a required step is open |
| `GET /status` | | `{version, startedChecks: [{key, status, value, at}], facts: [{key, value}]}` |
| `GET /updates` | | `Updates` |
| `POST /updates/check` | | `Updates` with `isChecking` true until the updater reports, 422 without an updater |
| `POST /updates/install` | `{version}` | `Updates` with a waiting run, 422 without an updater, for a version that is not on offer and while a run is open |
| `DELETE /updates/run` | | `Updates`, 422 when no run is waiting |
| `GET /workspaces` | | list of `SystemWorkspace` |
| `POST /workspaces` | `name, locale, timezone` | 201 with `SystemWorkspace`, the caller becomes the owner |
| `POST /workspaces/{id}/join` | | `SystemWorkspace`, the caller becomes an owner |
| `GET /audit` | `cursor` | list of `AuditEntry` |

Owners read the entries of their workspace at `GET /api/v1/workspaces/{workspace}/audit` with `member` and `cursor`. `member` is the id of a membership and finds what this person did and what was done to the person.

```ts
interface SystemSection {
  section: string
  values: Record<string, unknown>            // a secret is always null
  secrets: Record<string, boolean>           // whether each secret has a value
  origins: Record<string, 'interface' | 'server' | 'default'>
  fields: ModuleForm['fields']
  updatedAt: string | null
  updatedBy: { id: number; name: string } | null
}

interface Updates {
  version: string; isReleased: boolean       // a build without a version is replaced by hand only
  updater: { isConnected: boolean; seenAt: string | null; engine: 'quadlet' | 'compose' | null; version: string | null; command: string | null }   // command installs it, null while it reports
  available: { version: string; notes: string; publishedAt: string | null } | null   // null unless it is newer
  checkedAt: string | null; checkError: string | null; isChecking: boolean
  nextWindowAt: string | null                // the next start, null while automatic updates are off
  run: UpdateRun | null                      // the open one
  runs: UpdateRun[]                          // the last 20, the open one included
}

interface UpdateRun {
  id: number; from: string; to: string
  status: 'waiting' | 'running' | 'succeeded' | 'returned' | 'failed'
  step: 'download' | 'backup' | 'prepare' | 'switch' | 'verify' | null
  trigger: 'person' | 'automatic'; requestedBy: { id: number | null; name: string } | null
  message: string | null; backup: { name: string; bytes: number } | null
  startedAt: string | null; finishedAt: string | null      // startedAt is null while the run waits
}

interface SetupReport {
  steps: { key: 'administrator' | 'general' | 'sign-in' | 'mail' | 'updates' | 'application'; state: 'done' | 'skipped' | 'open'; isRequired: boolean }[]
  finishedAt: string | null
}

interface SystemWorkspace { id: number; slug: string; name: string; users: number; projects: number; role: 'owner' | 'member' | 'viewer' | null; createdAt: string }

interface AuditEntry {
  id: number; action: string
  actor: { id: number | null; name: string } | null      // null for the terminal and the server itself
  subject: { type: string; id: number | null; name: string } | null
  changes: { field: string; before: unknown; after: unknown }[]   // both are null for a secret
  ip: string | null; createdAt: string
}
```

| Section | Fields |
|---|---|
| `general` | `name, url, locale, timezone` |
| `mail` | `driver` with `none`, `smtp` or `graph`, `fromAddress, fromName, host, port, encryption` with `none`, `starttls` or `tls`, `username, password, tenant, clientId, authentication` with `secret` or `certificate`, `clientSecret, certificate, certificateKey, certificatePassphrase, mailbox, savesToSentItems` |
| `directory` | `isEnabled, label, hosts, port, encryption` with `none`, `starttls` or `ldaps`, `verifiesCertificate, caCertificate, baseDn, bindUsername, bindPassword, userFilter, usernameAttribute, nameAttribute, emailAttribute, idAttribute, createsAccounts, workspaceId, groupRoles: [{group, role}], defaultRole, syncsHourly` |
| `sso` | `isEnabled, label, issuer, clientId, clientSecret, scopes` as one text with spaces |
| `security` | `allowsPasswordSignIn, requiresTwoFactor` with `nobody`, `owners` or `everyone`, `sessionMinutes, allowsPrivateNetworks` |
| `data` | `eventDays, metricDays, queueSampleDays, maximumMegabytes, requestsPerMinute` |
| `alerting` | `escalateAfterMinutes, reminderHours, quietMinutesAfterRelease, resolveAfterDays, watchdogUrl, healthToken` |
| `updates` | `isAutomatic, startsAt` as `HH:MM`, `windowHours, days` with numbers from 1 for Monday to 7 for Sunday where an empty list means every day, `keepsBackups` |

- The secrets are `password`, `clientSecret`, `certificate`, `certificateKey`, `certificatePassphrase`, `bindPassword` and `healthToken`. A secret sent as `null` keeps the present one. It answers 422 when the address that receives it changes, and then it has to be entered again. DELETE is the way to remove one.
- A missing field returns to the value of the server.
- The test uses the values of the body without saving them, and it always answers 200 with a sentence. Values that are not valid appear in `details`. `input` is `{to}` for `mail` and `{username}` for `directory`, where the user name is optional.
- `certificate` is PEM text. It is secret because such a text may hold the key as well.
- The keys of the status are `database`, `queue`, `failedJobs`, `scheduler`, `live`, `mail`, `directory`, `storage` and `updates`, and `unknown` stands for a part that is turned off. The facts are `phpVersion`, `databaseVersion`, `databaseBytes`, `events`, `users`, `workspaces` and `url`. A large number of events is an estimate.
- Actions recorded here are `settings.updated`, `settings.reset`, `workspace.created`, `workspace.joined`, `workspace.updated`, `account.changed`, `update.requested`, `update.cancelled`, `update.finished`, `update.returned` and `update.failed`. An entry of the updater has no actor.

### Updates

The server holds no power over its containers. An updater on the host asks for its orders every minute through these commands in the web container. They end with 0 on success, 2 for input that is not valid, and 1 for a failure of the server. Reasons go to the error output.

| Command | Standard input | Standard output |
|---|---|---|
| `monitor:update:poll --engine= --updater-version=` | | `{action: 'none' or 'check' or 'install', runId, version, keepsBackups}` |
| `monitor:update:available` | `{version, digest?, notes?, publishedAt?}` or `{error}` | |
| `monitor:update:report {run}` | `{status, step?, message?, backup?: {name, bytes}}` | |

- The engine is `quadlet` or `compose`. The updater counts as connected for 5 minutes after it asked.
- A check is ordered when a person asks for it and when the last one is older than 6 hours.
- A run counts as running from the moment it is ordered. An order without any report is repeated after 2 minutes.
- An automatic update starts only inside the window, which belongs to the day it starts on. Each version is tried automatically once. A person can repeat it.
- `status` is `running`, `succeeded`, `returned` or `failed`. `running` needs a `step`. A report about a finished run changes nothing.
- An open run without a report for 30 minutes fails. A late final report still corrects its result.
- Versions follow semantic versioning without a leading letter. A pre release is never offered. The digest has the form `sha256:` with 64 hexadecimal digits.
- Notes keep a small part of Markdown. HTML, pictures and links to anything but web pages are removed. Long texts are cut. Input above 256 KB is refused.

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

An error body is `{message, stop, refresh_in?}`. With `stop` the sender discards its data and signs in again after `refresh_in` seconds. A 413 has no `Retry-After`, because the same body never fits. The same batch sent twice to `/api/ingest/nightwatch` within ten minutes is stored once. `/api/v1/ingest/events` does the same for a repeated `Idempotency-Key` header, whose value the sender chooses for each batch.

The `payload` of a stored exception holds `exceptionClass`, `message`, `file`, `line` and `trace` in the shape of `ProblemDetail.context`. A job attempt, a request and a task hold the text of their exception in `message`.

A batch that is no valid JSON, because one relayed message was broken, still delivers every record that starts with `{"t":"` or `{"v":1,"t":"`. The broken message is dropped. The answer is 400 only when no record can be read.

A scheduled task may report its start with the status `started`, as a `scheduled-task` record or as an event of the type `scheduled_task`. It is stored on the task and creates no event. The task then counts as running until it ends, for at most three usual durations or one hour, whichever is longer. A run that did not end by then is reported as unfinished.

### Records of the Laravel extension

The extension writes to the same local socket as the official package, so an application has one connection and one intake path. `POST /api/ingest/nightwatch` therefore accepts these record types beside the official ones. The fields after `t` match the body of the endpoint named in the table.

| `t` | Same body as |
|---|---|
| `monitor-event` | one entry of `/ingest/events` |
| `monitor-heartbeat` | `/ingest/heartbeat` |
| `monitor-queues` | `/ingest/queues` |
| `monitor-schedule` | `/ingest/schedule` |

### Webhook channel

A webhook receives a POST with this body. `X-Monitor-Timestamp` holds the unix time and `X-Monitor-Signature` the hexadecimal HMAC SHA256 of the timestamp, a dot and the body, with the secret of the channel as the key.

```ts
interface WebhookBody {
  event: 'opened' | 'worsened' | 'reopened' | 'reminder' | 'escalated' | 'resolved' | 'digest' | 'issue_flood' | 'test'
  title: string; summary: string
  problem: {
    id: number; title: string; kind: string; severity: Severity; state: ProblemState; occurrences: number
    url: string; facts: { label: string; value: string }[]
  } | null                                   // null for digest, issue_flood and test
  place: { project: string; environment: string; isProduction: boolean; service: string | null } | null
  items: { title: string; severity: Severity; place: string; note: string; url: string }[]   // the problems of a digest
}
```

`extensions/laravel/tests/Fixtures/webhook.json` is an example that the tests of both sides use.

### State of the monitor

| Path | Answer |
|---|---|
| `GET /readyz` | `{status}` with 200 while the database answers, otherwise 503 |
| `GET /healthz` | `{status}` with 200 for `pass` and `warn`, and 503 for `fail`, with `checks` for a caller on the same host or with the token of `MONITOR_HEALTH_TOKEN` |

Both use the format `application/health+json` and need no sign in. `docs/operations.md` explains them.

### Local socket

The local agent listens on `127.0.0.1:2407`. One message is `<length>:v1:<token hash>:<json array of records>`, where the length covers everything after the first colon and the token hash is the first seven characters of the xxh128 hash of the environment token. The agent answers `2:OK`. The message `PING` in place of the JSON array is a liveness test.

# Zabbix export

Zabbix receives one JSON summary and splits it into items. It never sees error texts, routes or users.

A scheduled command prepares the summary every 30 seconds and saves it. A request returns the saved text, so a frequent reader costs the server almost nothing.

## Reading over HTTP

1. Create an export in the settings of the workspace and copy its token. The token is shown once and can only read this export.
2. Import `server/resources/zabbix/template-http.yaml` in Zabbix under Data collection, Templates. It needs Zabbix 7.0 or newer.
3. Create a host without an interface and link the template `Monitored applications by HTTP`.
4. Set the macros `{$MONITOR.URL}`, for example `https://monitor.example.com`, and `{$MONITOR.TOKEN}` on that host.

The first values arrive within two minutes. Discovery repeats with every change of the list, and an entry that disappears from the summary is deleted after seven days.

## Sending to Zabbix

Use this way when Zabbix cannot reach the monitor. The server sends the same summary over the Zabbix sender protocol after each preparation.

1. Import `server/resources/zabbix/template-push.yaml` and link the template `Monitored applications by push` to a host.
2. Set `pushHost`, `pushPort` and `pushHostName` of the export. The host name must equal the technical name of the host in Zabbix. The default port is 10051.
3. Limit the item `monitor.summary` of the host to the address of the monitor with its field Allowed hosts.

The sender protocol has no encryption and no password, so use it only inside a trusted network or a tunnel. A refused summary leaves a warning with the reason in the log of the server.

## Configuration of an export

| Field | Meaning |
|---|---|
| `projectIds` | Chosen projects, empty for all |
| `environmentIds` | Chosen environments, empty for all. With both lists an environment must match both |
| `includeServices` | Status, problems, last contact and release of services |
| `includeQueues` | Waiting jobs, oldest due job and failures of queues |
| `includeRequests` | Requests, server errors and response time of environments |
| `pushHost`, `pushPort`, `pushHostName` | Receiver of the sender protocol, empty for reading only |

## Triggers

One trigger is on. `The summary of the application monitor stopped updating` fires when no summary arrives for five minutes or when the newest one is older than five minutes. It covers a stopped scheduler, an unreachable server and a refused token.

The other triggers are discovered as disabled, because the monitor sends its own notifications. Enable them in the discovery rules when Zabbix should alert as well.

| Trigger | Fires when |
|---|---|
| environment is critical | the status is critical |
| server errors | every reading of five minutes is above `{$MONITOR.SERVER.ERRORS}` per minute |
| service is critical or silent | the status is critical or silent |
| service has a warning | the status is warning |
| queue does not move | the oldest due job waits longer than `{$MONITOR.QUEUE.AGE}` |
| jobs fail | more than `{$MONITOR.QUEUE.FAILURES}` jobs failed in the last hour |

## Status values

| Number | Meaning |
|---|---|
| 0 | OK |
| 1 | Warning |
| 2 | Critical |
| 3 | Silent, the service stopped reporting |
| 4 | Unknown, nothing was reported yet |

The template holds the same table as the value map `Monitor status`.

## Format

`GET /export/zabbix` with `Authorization: Bearer <token>`.

```json
{
  "meta": { "generatedAt": 1777636830, "version": 1 },
  "environments": [{
    "id": "environment-1", "name": "Production", "project": "Shop", "isProduction": 1,
    "status": 1, "openWarnings": 2, "openCriticals": 0, "lastContact": 1777636815, "release": "1.4.0",
    "requestsPerMinute": 20.4, "serverErrorsPerMinute": 0.2, "p95Milliseconds": 195.39
  }],
  "services": [{
    "id": "service-4", "name": "Worker", "environment": "Production", "project": "Shop",
    "status": 0, "openWarnings": 0, "openCriticals": 0, "lastContact": 1777636820, "release": "2.0"
  }],
  "queues": [{
    "id": "queue-7", "name": "redis:mail", "environment": "Production", "project": "Shop",
    "waiting": 12, "oldestDueSeconds": 40, "failuresLastHour": 2
  }]
}
```

- Times are unix times in seconds.
- An `id` stays the same when the name changes, so the history of an item survives a new name.
- `lastContact` and `p95Milliseconds` are absent when there is nothing to report.
- Values of requests are averages of the last five complete minutes.
- Problems hidden beneath another problem and muted problems are not counted, and a muted problem does not change the status of its environment.

The answer carries an `ETag`, and a request with a matching `If-None-Match` receives status 304. A wrong token receives 401. Status 503 means that the first summary is not ready.

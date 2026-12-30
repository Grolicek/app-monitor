# Operations

How to notice that the monitor itself is in trouble.

## Notice in the interface

An owner sees one notice at the top of every page while one of these is true.

| Finding | When | What to do |
|---|---|---|
| The scheduler is not running | It has not run for 3 minutes | Start `php artisan schedule:work`, or call `php artisan schedule:run` every minute |
| The queue does not move | A due job waits longer than 5 minutes | Start `php artisan queue:work` |
| An active check does not run | It is 10 minutes late while the scheduler and the queue work | Look into the log of the server for the reason |
| Debug mode is on | `APP_DEBUG` is on while `APP_ENV` is `production` | Set `APP_DEBUG=false` and restart |
| The certificate for mail ends soon | It ends within 21 days, or it cannot be read | Create a new one as [Mail through Microsoft 365](install.md#mail-through-microsoft-365) shows |
| Nobody is notified yet | The workspace has no active channel, and nobody receives personal mail | Add a channel in the settings or turn on the mail of a person |

The notice needs somebody who looks at it. The next sections cover the time when nobody does.

## The host

`monitor-setup status` shows whether each part runs and ends with status 1 when one does not. `monitor-setup install` starts what stands still and changes nothing else.

## A way back in

These commands work without the interface. They help when a wrong value of a directory, of mail or of the sign in locks people out.

```sh
docker compose exec web php artisan monitor:settings directory
docker compose exec web php artisan monitor:settings directory --reset
docker compose exec web php artisan monitor:administrator you@example.com
docker compose exec web php artisan monitor:administrator you@example.com --local
```

The first one shows the values in use and where each one comes from, without any secret. The second one drops the saved values of the section, so the ones of `.env` count again. The sections are `general`, `mail`, `directory`, `sso`, `security`, `data` and `alerting`. The third one makes a person an administrator, and `--revoke` takes the right away. One active administrator always remains. The last one also gives an account of the directory or of single sign on a password of this server, and shows a link that sets it. No mail is needed for that.

Administrators sign in with their password even while passwords are turned off for everybody else.

A different `APP_KEY` makes the saved settings unreadable. The server then uses the values of `.env` and notes `Saved settings cannot be decrypted` in the log. Bring the former key back, or reset each named section and enter it again.

## Status and audit log

The page Status under System shows the database, the queue, failed jobs, the scheduler, live pages, mail, the directory and the storage. The answer about the directory is up to one minute old.

The audit log tells who changed settings, workspaces, people and their access. An entry keeps the names as text, so it stays readable after a person is gone. A secret appears only as changed. Entries are deleted after 400 days.

## Health addresses

`GET /readyz` answers 200 while the database is reachable and 503 otherwise. Use it for the health check of a container or a load balancer. It does not look at the scheduler or the queue, because a restart of the web server repairs neither.

`GET /healthz` reports on the whole monitor in the format `application/health+json`.

| Check | `fail` | `warn` |
|---|---|---|
| `database:responseTime` | The database does not answer | |
| `scheduler:lastRun` | No run for 3 minutes | |
| `queue:oldestJob` | A due job waits longer than 5 minutes | |
| `application:debugMode` | | Debug mode is on in production |
| `mail:certificate` | | The certificate ends within 21 days or cannot be read. The check appears only when mail uses a certificate |

The answer has status 503 for `fail` and 200 for `pass` and `warn`. Everybody receives the overall status. The checks appear for a caller on the same host and for a request with the token of the page Alerting under System or of `MONITOR_HEALTH_TOKEN`.

```sh
curl -H "Authorization: Bearer $MONITOR_HEALTH_TOKEN" https://monitor.example.com/healthz
```

A request that carries a header such as `X-Forwarded-For` counts as foreign even when it comes from the same host. A reverse proxy on the same host therefore has to set that header, as every common one does by default or in its usual configuration.

## Updates

The page Updates under System shows the version, the one on offer and the last runs. It needs the updater, which `monitor-setup change --updater on` turns on. While the updater has not asked for 5 minutes, the page says so and offers nothing.

A look for a new version already pulls the image, so an installation later starts quickly.

| Step | What happens | When it fails |
|---|---|---|
| Download | Checks the free space, pulls the image, reads its version and refuses one that is not newer | Nothing changed |
| Backup | Writes a dump of the database for the owner only and reads all of it back | Nothing changed |
| Prepare | Runs the migrations with the new image, then starts it beside the running one without an address and asks it for five pages | The version in use keeps running |
| Switch | Stops the worker, restarts the web role with the new image | The updater goes back |
| Verify | Asks the same pages again, from outside as well, starts the worker, starts the scheduler and waits for its first run | The updater goes back |

A run that failed before the switch says failed. A run that went back says returned. Neither version is installed automatically a second time, and a person can still try it again. An error of the new version that none of these questions touches stays unnoticed, and then `monitor-updater back` helps.

The former image waits as `localhost/monitor-server:previous`. A way back only exchanges the image. The database stays as it is, because each version works with the database of the next one, so nothing collected in the meantime is lost. `podman image prune --all` and `docker image prune --all` remove that image, so leave them out of scheduled jobs.

When the updater or the host stops in the middle, the next run goes on at the same step. After three interruptions it gives up before the switch and goes back after it. Reports that cannot be delivered wait on the host for up to a day.

After a success the updater takes its own new version out of the image for the next run. Whoever can publish at the address in `IMAGE` can therefore run programs as the user of the updater, so protect that address like the host itself.

The updater writes to the journal, or to the file of the cron line.

```sh
journalctl --user --unit monitor-updater
```

### What senders notice

The web role is away for one to four seconds, once in an update and once more when it goes back.

| Sender | With Podman and its socket | With Docker Compose |
|---|---|---|
| Agent | Keeps its records and sends them again | The same |
| Laravel extension | Sends through the agent. `monitor:deploy` tries for half a minute | The same |
| Node extension | Keeps its events and sends them again with the same key | The same |
| Other senders | The request waits and is answered | The connection is refused, so the sender has to repeat |

With Docker Compose let your own scripts repeat, for example with `curl --retry 5 --retry-all-errors`. A script that repeats events should send an `Idempotency-Key` header with one value for each batch, because an answer can get lost after the events were stored.

An error of the new version is a different matter. When it answers with errors in the seconds after the switch, only senders that repeat keep their data. The trial beside the running version exists to find such a version earlier.

## Test of mail

This command sends one message with the mailer in use and explains a failure in one sentence. `--mailer=smtp` or `--mailer=graph` tests another one.

```sh
docker compose exec web php artisan monitor:mail you@example.com
```

A success means that the mail server accepted the message. The delivery can still fail later, and the mailbox that sends then receives the report about it.

## Live pages

The mark in the interface says whether a page follows changes live or asks on its own. Asking is slower and shows the same data.

| Setting | Meaning |
|---|---|
| `MONITOR_LIVE_HUB` | Address of the hub for the worker and the scheduler, set by the Compose file and the units. An empty value turns live pages off |
| `MONITOR_LIVE_KEY` | Secret for the keys of the hub. An empty value derives them from `APP_KEY`. It has to be the same in every role |

Port 8082 of the web role takes signals from the other roles. Do not publish it. A person who signs out or leaves a workspace receives signals for 3 more minutes at most, and a signal never contains monitored data.

When pages stay on asking, look for `The live hub did not take a signal` in the logs of the worker and the scheduler, and check that the reverse proxy does not buffer `/.well-known/mercure`.

## Outside heartbeat

A stopped monitor cannot report its own end. Enter the address of an outside heartbeat service on the page Alerting under System, or set `MONITOR_WATCHDOG_URL`. The scheduler calls it with a GET every minute, and the service raises the alarm when the calls stop. Allow it two or three missed minutes.

```sh
MONITOR_WATCHDOG_URL=https://heartbeat.example.com/ping/your-key
```

`php artisan monitor:watchdog` makes one call and tells whether it worked. A failed call is noted in the log without the address, because the address often holds a key.

The calls prove that the scheduler runs. They do not prove that the queue moves, so watch `/healthz` as well when the outside service can do that.

## Two installations that watch each other

Two installations in different places can take the role of the outside service for each other. Each one is an ordinary service of the other and uses the ordinary heartbeat endpoint.

1. In installation A create a project with the platform `other` for installation B, add a production environment and copy its token.
2. On the host of B send a heartbeat to A every minute, but only while B is healthy. A cron entry is enough, and it does not depend on the scheduler of B.

```sh
* * * * * curl -fsS -o /dev/null http://127.0.0.1:8000/healthz && curl -fsS --retry 5 --retry-all-errors -o /dev/null -X POST -H "Authorization: Bearer TOKEN_FROM_A" -H "Content-Type: application/json" -d '{"service":"Monitor B","kind":"application","expectedEverySeconds":60}' https://monitor-a.example.com/api/v1/ingest/heartbeat
```

3. Turn off observe mode of that project in A, so that A sends a notification when the heartbeats stop.
4. Repeat the steps in the other direction.

When B stops, its heartbeats stop, and A reports a silent service after 3 missed minutes. The first `curl` fails on a stuck scheduler or queue as well, so A learns about those too.

Replace `127.0.0.1:8000` with the address where B listens on its own host. When the agent already runs beside B, an entry in its `[[services]]` that reads `/healthz` does the same work and also shows which part of B fails.

A check of the type health report in A is the shorter way when A can reach B over the network. It reads `https://monitor-b.example.com/healthz` and needs nothing on the host of B.

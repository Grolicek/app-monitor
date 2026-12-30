# Agent

The agent is one small program that runs beside the monitored applications. It takes records from Laravel applications on a local socket and sends them compressed to the monitor. It also reads the health reports of services on its own host and sends a heartbeat of its own. It only opens outgoing connections to the monitor.

One agent serves several applications. Each application has its own token, and the agent sorts messages by the hash of that token.

## Start

1. Create `/etc/monitor-agent/config.toml` from `agent/packaging/config.example.toml`.
2. Run `monitor-agent check`. It validates the file, signs in with every token and reads every service once.
3. Run `monitor-agent run`, or install one of the units below.

An application with one token needs no file at all.

```sh
MONITOR_SERVER=https://monitor.example.com MONITOR_TOKEN=... monitor-agent run
```

The official Laravel package sends to `127.0.0.1:2407` by default, so the application needs only its `NIGHTWATCH_TOKEN`. Only one agent can use that address, so stop the official agent first.

## Commands

| Command | Effect |
|---|---|
| `run` | Works until SIGTERM or SIGINT |
| `check` | Explains in plain words what works, and ends with status 1 when something does not |
| `status` | Pings the local socket, which suits a container health check. It says nothing about the monitor |
| `version` | Prints the version |
| `help` | Lists the commands |

`--config FILE` or `MONITOR_CONFIG` selects another file.

## Settings

| Key | Default | Meaning |
|---|---|---|
| `server` | required | Address of the monitor, a path prefix is allowed |
| `ca_file` | none | PEM file with extra trusted authorities. The public authorities are built in |
| `host` | name of the machine | Name of this host, best set in a container |
| `state_folder` | none | Folder for records that could not be sent before a stop. It should belong to one agent |
| `log` | `info` | `error`, `warning`, `info` or `debug` |
| `relay.enabled` | `true` | Turns the local socket off for a host with services only |
| `relay.listen` | `127.0.0.1:2407` | Local address for applications |
| `relay.connections` | 128 | Local connections served at once, others wait |
| `relay.message_megabytes` | 8 | Largest message, and the memory shared by all messages being read |
| `relay.buffer_megabytes` | 8 | Compressed records kept for all applications together |
| `relay.batch_seconds` | 10 | Longest wait before records are sent |
| `heartbeat.name` | `Agent` and the host | Name of the agent as a service |
| `heartbeat.every_seconds` | 60 | Time between heartbeats |

Every entry of `[[applications]]` has a `name` and exactly one of `token`, `token_file` and `token_env`. A token file suits container secrets.

Every entry of `[[services]]` has these keys.

| Key | Default | Meaning |
|---|---|---|
| `name` | required | Name of the service in the monitor |
| `url` | required | Address of the health report |
| `application` | the only one | Application whose token is used |
| `socket` | none | Path of a unix socket that is used in place of the network |
| `kind` | none | Kind of the service |
| `every_seconds` | 30 | Time between readings, at least 5 |
| `timeout_seconds` | 5 | Longest wait for the report, at most 30 |

These variables win over the file.

| Variable | Setting |
|---|---|
| `MONITOR_SERVER`, `MONITOR_CA_FILE`, `MONITOR_HOST`, `MONITOR_LOG` | the key with the same name |
| `MONITOR_LISTEN` | `relay.listen` |
| `MONITOR_STATE_FOLDER` | `state_folder` |
| `MONITOR_TOKEN` or `MONITOR_TOKEN_FILE` | adds one application |
| `MONITOR_APPLICATION` | name of that application, `application` by default |

## Records

The agent answers `2:OK` as soon as a message is complete. It joins messages into batches without parsing the records and compresses them at once, so only compressed data waits in memory. A batch is sent when it holds 6 MB of records or is 10 seconds old. While the monitor is unreachable the current batch keeps growing up to 6 MB.

| Answer of the monitor | Reaction |
|---|---|
| Accepted | The batch is released |
| 401 or 403 | The agent signs in again and keeps the batch |
| 400, 413, 415 or 422 | The batch is dropped and logged, because it would fail again |
| Anything else, or no answer | The batch is kept and sent again after 2.5 seconds, growing to one minute |
| 5xx or no answer, three times for the same batch while signing in works | The batch steps aside for 5 to 30 minutes and others are sent before it |
| `Retry-After` or `refresh_in` | The agent waits as long as the monitor asks |
| `stop` | The agent sends nothing until it signs in again after `refresh_in`, or after 15 minutes without it. Records wait in the buffer |

A batch aside is dropped with one line in the log after five more failures while other batches arrive, which takes more than an hour. When nothing else arrives it may be an outage, so it is dropped only after 20 failures, which takes more than six hours. While signing in fails as well, nothing is counted and nothing is dropped.

When the buffer is full, the oldest batch of the application that uses the most memory is dropped. The next heartbeat reports the number of lost messages as a warning.

A batch is sent again when the answer is lost, so a batch can arrive twice. Records in memory are lost when the process is killed. On SIGTERM the agent finishes open messages for up to one second and sends the rest for up to five seconds.

With `state_folder` it then writes what is left to files that only its user can read, and the next start sends them first. The folder takes no more than `relay.buffer_megabytes`. A file stays until its batch is delivered or dropped. Both units and the Compose file set the folder. When it cannot be used, the agent says so and works without it.

## Health reports

The agent reads each service with a GET request and forwards a JSON object unchanged together with its HTTP status. A report may have 256 kB. When a service does not answer, or answers with something else, the monitor receives the reason. Redirects are not followed.

## Safety

- The local socket has no sign in beyond the token hash, as in the official agent. Keep it on a loopback address or inside a private container network.
- A message must arrive within five seconds. Broken, slow and oversized messages are closed without an answer.
- A message with invalid JSON makes the monitor refuse the whole batch it is part of. Batches never mix applications.
- When the monitor uses https, the agent refuses an ingest address without it.
- Logs hold names, counts, status codes and the short message of the monitor. They never hold tokens or records. Repeated warnings are limited to one a minute.

## Installation

Build the image from the folder `agent`.

```sh
podman build -f packaging/Containerfile -t monitor-agent .
```

The image holds only the static program and runs as user 65532. Pass `--format docker` to keep the built in health check, because the OCI format has none. The Quadlet unit defines its own.

| File | Use |
|---|---|
| `packaging/monitor-agent.socket` | The local address, which systemd keeps open for both units |
| `packaging/monitor-agent.container` | Quadlet unit with a read only root and a container secret |
| `packaging/monitor-agent.service` | systemd unit for the plain program |

In a container `127.0.0.1` is the container itself. The Quadlet unit uses the network of the host for that reason. In a private container network set `relay.listen` to `0.0.0.0:2407` and publish no port. The Compose file keeps the records in a volume, and there the socket refuses for a moment during a restart.

Tokens reach the units as files, so `token_file` is `/run/secrets/shop-token` with Quadlet and `/run/credentials/monitor-agent.service/shop-token` with systemd.

Both units need `monitor-agent.socket` in the folder for systemd units. systemd owns the address, so messages wait while the agent restarts and none is refused. `relay.listen` has to name the same address, because `status` asks there.

Without tokens in it, the configuration file may be readable by everyone. The user of the container or unit must be able to read it.

## Updates

The Quadlet unit follows the tag `stable` of the published image. Put the address of the repository into it and turn on the timer of Podman.

```sh
sed -i 's|ghcr.io/OWNER/REPOSITORY|ghcr.io/your-account/your-repository|' ~/.config/containers/systemd/monitor-agent.container
systemctl --user daemon-reload
systemctl --user enable --now monitor-agent.socket podman-auto-update.timer
```

Podman restarts the agent with the new image and waits until it is healthy. When it is not, Podman goes back to the former image on its own. For an image you build yourself, name it in `Image` and remove the line `AutoUpdate`.

The plain program has no updates of its own. Replace the file and restart the unit.

## Development

`cargo test`, `cargo clippy --all-targets -- -D warnings` and `cargo fmt --check` run in the image `docker.io/library/rust:1-alpine`. The tests read `server/tests/Fixtures`, so mount the whole repository.

`examples/load.rs` measures a running agent. It plays the monitor on `127.0.0.1:8961` and sends messages to `127.0.0.1:2407`.

```sh
MONITOR_SERVER=http://127.0.0.1:8961 MONITOR_TOKEN=proof-token monitor-agent run &
cargo run --release --example load -- $! ../server/tests/Fixtures/nightwatch-delivery.json 1000 30
```

<h1 align="center">
    <a href="https://github.com/Grolicek/app-monitor">
        <picture>
            <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.svg">
            <img src="docs/images/logo-light.svg" height="64" alt="App Monitor">
        </picture>
    </a>
</h1>

<p align="center">
    <a href="https://github.com/Grolicek/app-monitor/actions/workflows/tests.yml"><img src="https://github.com/Grolicek/app-monitor/actions/workflows/tests.yml/badge.svg?branch=master" alt="Tests"></a>
    <a href="https://github.com/Grolicek/app-monitor/releases/latest"><img src="https://img.shields.io/github/v/release/Grolicek/app-monitor" alt="Latest release"></a>
    <a href="LICENSE"><img src="https://img.shields.io/github/license/Grolicek/app-monitor" alt="Licence"></a>
</p>

A self hosted monitor that tells the right person what is broken.

It watches the requests, jobs, queues, scheduled tasks and services of many applications, turns a flood of repeats into one problem and says when it starts and when it ends.

![The overview names the most urgent problem and shows the last 24 hours of every application](docs/images/overview.png)

## What it does

- **Laravel in detail.** Exceptions, failed jobs, queues that do not move, slow routes and scheduled tasks that never ran.
- **Everything else as well.** Heartbeats, health reports in the `application/health+json` format, HTTP checks and certificates.
- **Quiet by design.** A failure that repeats three hundred times is one problem, not three hundred messages. Problems hide beneath the outage that caused them, and a new project starts in observe mode.
- **Messages where you are.** Mail, Nextcloud Talk and signed webhooks, issues in GitLab and GitHub, and a summary for Zabbix.
- **Small.** One image, PostgreSQL and nothing else. A quiet server uses less than 200 MB of memory with its database, and the agent less than 15 MB.
- **Yours.** The data stays on your host, and private data is removed before it is stored.

![A problem shows the message, the stack trace, its history and what it affects](docs/images/problem.png)

## Install it

One command on a Linux host with Podman 5 or newer, or Docker with Compose.

```sh
curl -fsSL https://github.com/Grolicek/app-monitor/releases/latest/download/install.sh | bash
```

It looks at the host, asks up to three questions with a suggested answer and prints a link. The link opens a guided setup in the browser for the administrator, the address, sign in, email, updates and the first application. Values that can be found out are filled in and wait for your approval.

`monitor-setup change` changes an answer later and `monitor-setup status` shows whether everything works. [The installation guide](docs/install.md) covers TLS, an own proxy, backups and running without a terminal.

The project is young and its name is a working title.

## Documentation

| Page | Content |
|---|---|
| [Installation](docs/install.md) | Install, connect applications, update, back up, restore |
| [Operations](docs/operations.md) | Notice when the monitor itself is in trouble |
| [Directory](docs/directory.md) | Sign in through Active Directory or LDAP |
| [Languages](docs/languages.md) | Which ones there are and how to add one |
| [Agent](docs/agent.md) | The small program beside your applications |
| [Zabbix](docs/zabbix.md) | The export and its templates |
| [Extensions](extensions/README.md) | Laravel and Node |
| [API](docs/api.md) | Every endpoint of the interface and of machines |
| [Architecture](docs/architecture.md) | How the parts fit together and how to add a module |

## Layout

| Path | Content |
|---|---|
| `server/` | The Laravel application with the web, worker and scheduler roles |
| `agent/` | The Rust agent |
| `extensions/` | One folder per monitored platform |
| `packaging/` | Container files, systemd units and the end to end proof |

`node packaging/e2e/run.mjs` builds the images and proves the whole chain with real clocks in about 20 minutes. It needs Podman and Node 24.

`node packaging/e2e/update.mjs` proves that an update loses no record, in about five minutes. It needs a user session of systemd as well. The option `--interruptions` kills the updater in every step, and `--failures` breaks the registry, the disk, the dump, the migration, the new version and the host.

`node packaging/e2e/setup.mjs` installs, changes, breaks, removes and takes over the monitor on throwaway hosts, with Podman and with Compose.

## Licence

The server and everything outside `extensions/` use the GNU Affero General Public License 3.0 in `LICENSE`. The extensions use the MIT licence in `extensions/LICENSE`.

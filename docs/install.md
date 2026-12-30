# Installation

One command on a Linux host installs the monitor. Everything else happens in the browser.

```sh
curl -fsSL https://github.com/OWNER/REPOSITORY/releases/latest/download/install.sh | bash
```

`OWNER/REPOSITORY` is the address of the repository on GitHub. `README.md` shows it.

The command looks at the host, asks up to three questions with a suggested answer, starts the monitor and prints a link. The link opens the setup in the browser and works until the first administrator exists. When something is missing on the host, the command says what to run and changes nothing.

## What you need

- A Linux host for amd64 with 1 GB of free memory, two processors and 3 GB of free disk space. [Sizing](#sizing) has the details.
- Podman 5 or newer with systemd for an ordinary user, or Docker with Compose. The command prefers Podman when both are there.

The proof of this page runs on Podman 5 and on Docker Compose with the Docker compatible socket of Podman. Docker Engine itself is untested.

## The questions

| Question | Suggested answer |
|---|---|
| How do people reach the monitor? | From the local network when the host has a private address, otherwise only from this host |
| Install updates from the browser? | Yes |
| Do applications on this host send to the monitor? | No. The agent needs the token of an environment, which the browser shows later |

Every answer has an option, so the command also works without a terminal.

```sh
curl -fsSL https://github.com/OWNER/REPOSITORY/releases/latest/download/install.sh | bash -s -- --yes --reach domain --address monitor.example.com
```

| Option | Meaning |
|---|---|
| `--reach` | `host`, `network`, `domain` or `proxy` |
| `--address` | Name, domain or public address in the browser |
| `--port`, `--https-port` | Ports, the first free one from 8080 on by default, and 80 and 443 with a domain |
| `--proxy` | Address of a reverse proxy on another host |
| `--updater on`, `--updater off` | Updates from the browser |
| `--agent on`, `--agent off` | The agent for applications on this host |
| `--agent-token-file` | File with the token of the agent, `-` reads the input |
| `--engine` | `quadlet` for Podman or `compose` for Docker |
| `--yes` | Takes the suggested answers |
| `--dry-run` | Shows what would happen |

## Change something later

The command leaves the program `monitor-setup` in `~/.local/bin`.

| Command | Effect |
|---|---|
| `monitor-setup change` | Asks the questions again with the present answers |
| `monitor-setup change --port 8090` | Changes one thing and asks nothing |
| `monitor-setup change --agent on` | Turns the agent on and asks for its token |
| `monitor-setup status` | Shows the address, the parts and whether they work |
| `monitor-setup link` | Prints the link of the setup again |
| `monitor-setup install` | Checks everything, starts what stands still and finishes an interrupted run |
| `monitor-setup remove` | Removes the monitor and keeps the data, the keys and the settings |
| `monitor-setup remove --data` | Deletes those and the backups as well |

- A run changes only what differs. The updater and the agent change without a restart of the monitor.
- The key of the installation and the password of the database are created once and never replaced.
- When the monitor does not start with a change, the program brings the former files back and says why. An interrupted run does the same, and the next run finishes one that was killed.
- An installation made by hand is found, shown and taken over with its data. The former files stay in `~/.local/share/monitor/before-setup`.
- A unit `monitor-agent.container` that you wrote yourself stays as it is.

## Files

| Place | Content |
|---|---|
| `~/.config/monitor/server.env` | Settings with Podman |
| `~/.config/monitor/.env`, `compose.yaml` | Settings, keys and services with Docker Compose. A folder used by hand before stays in use |
| `~/.config/containers/systemd/monitor` | Units with Podman. Put own additions into a folder such as `monitor-web.container.d`, because the files themselves are replaced |
| `~/.config/monitor/updater.env` | Settings of the updater |
| `~/.local/share/monitor/backups` | Backups of the database |

With Podman the key and the password are secrets of Podman. Keep a copy of the key with your backups and away from the host, because a backup cannot be used in full without it.

```sh
podman secret inspect --showsecret --format '{{.SecretData}}' monitor-app-key
grep ^APP_KEY= ~/.config/monitor/.env
```

The first line is for Podman and the second one for Docker Compose.

## Addresses and TLS

### The monitor obtains the certificate itself

```sh
monitor-setup change --reach domain --address monitor.example.com
```

The name has to lead to this host, and ports 80 and 443 have to be reachable from the internet. The certificate and its renewal are automatic, and plain HTTP leads to HTTPS. With Podman an ordinary user needs the right to open port 80, and the program prints the command for it. A public certificate is untested here.

### Behind your own reverse proxy

```sh
monitor-setup change --reach proxy --address https://monitor.example.com
```

The monitor then listens on the loopback address and trusts every sender of `X-Forwarded-` headers, which only a program on this host can reach. Name a proxy on another host with `--proxy 192.0.2.20`. The monitor then listens on every address and trusts only that one.

The proxy has to pass the original name and scheme and accept bodies of 26 MB. An example for nginx follows.

```nginx
location / {
    client_max_body_size 26m;
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Host $host;
    proxy_set_header X-Forwarded-Proto https;
}
```

Open pages follow changes over a long answer from `/.well-known/mercure`. nginx passes it on without buffering, because the answer carries `X-Accel-Buffering: no`. Do not ignore that header, and keep `proxy_read_timeout` above 30 seconds. Another proxy must not buffer or compress this path. The pages fall back to asking every 15 to 60 seconds when the stream does not get through.

## Commands inside the server

Several sections write `docker compose exec web`. With Podman, `podman exec monitor-web` takes its place. With Docker Compose, run them in the folder of `compose.yaml`, which is `~/.config/monitor`. After a change by hand in the settings, `systemctl --user restart monitor-web monitor-worker monitor-scheduler` or `docker compose up --detach` applies it.

systemd owns the address of the monitor with Podman and hands it to the container. While the web role restarts, connections wait and nobody is refused. A connection also starts a stopped web role, so stop the socket as well when the monitor has to stay down.

```sh
systemctl --user stop monitor-web.socket monitor-web monitor-worker monitor-scheduler
```

## Settings of the installation

An administrator finds the settings of the whole installation under System. They cover the name and address, mail, a directory, single sign on, security, the storage of data and alerting. Every page can be tested before it is saved.

- A value from `server.env` or `.env` is the starting value. A page saved in the interface wins over it, and the page offers a way back to the values of the server.
- A saved change counts at once for every role, also for a running worker. Nothing has to be restarted. A change in `.env` still needs `docker compose up --detach`.
- Secrets are stored encrypted with `APP_KEY` and are never shown again. A new server address asks for its secret again.
- The database, `APP_KEY`, `MONITOR_LIVE_HUB`, `MONITOR_DOMAIN` and `MONITOR_TRUSTED_PROXIES` stay in `.env`, because the server needs them to start.
- The address on the page General is the one used in links. It does not obtain a certificate and does not open a port.

[Operations](operations.md#a-way-back-in) shows how to undo a wrong value from the terminal.

## The first alert

1. Open Settings, Notifications and add a channel. Channels are for shared places. Each person can also turn on own mail for chosen projects. A webhook, a Nextcloud Talk conversation and mail are available. Mail needs a mail server first, either on the page Mail under System or in the `MAIL_` lines of `.env`. [Mail through Microsoft 365](#mail-through-microsoft-365) needs no SMTP. `docker compose exec web php artisan monitor:mail you@example.com` sends a test message.
2. Press Send test.
3. Open Settings, Projects, create a project with the platform `other` and turn observe mode off. Observe mode shows problems and sends nothing.
4. Add an environment, mark it as production and copy its token.
5. Send one heartbeat that promises another one every minute.

   ```sh
   curl --retry 5 --retry-all-errors -X POST http://127.0.0.1:8080/api/v1/ingest/heartbeat \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Content-Type: application/json" \
     -d '{"service":"Importer","expectedEverySeconds":60}'
   ```

6. Wait. The promise is broken, so an alert arrives after four to six minutes.
7. Send the heartbeat again. The recovery arrives within two minutes.

## Connect an application

Create a project and an environment in the interface. The environment shows its token once. The address in the examples is `https://monitor.example.com`.

### Agent

The agent runs beside your applications. On the host of the monitor one command asks for the token and starts it.

```sh
monitor-setup change --agent on
```

On another host run its image.

```sh
docker run --detach --name monitor-agent --restart unless-stopped --network host --read-only \
  --env MONITOR_SERVER=https://monitor.example.com --env MONITOR_TOKEN=YOUR_TOKEN ghcr.io/OWNER/REPOSITORY-agent:stable
docker exec monitor-agent /monitor-agent check
```

### Laravel

The extension is not in a public registry. Copy `extensions/laravel` beside the application, or into it, and register the folder.

```sh
composer config repositories.monitor '{"type": "path", "url": "../monitor/extensions/laravel", "options": {"symlink": false}}'
composer require "monitor/laravel:*@dev"
```

Add both values to `.env` of the application and let the extension prove the connection.

```sh
MONITOR_URL=https://monitor.example.com
MONITOR_TOKEN=YOUR_TOKEN
```

```sh
php artisan monitor:install
```

The agent has to run on the same host. Restart the workers afterwards with `php artisan queue:restart`. `extensions/laravel/README.md` explains the rest.

### Node

The package has no dependencies and talks to the monitor directly, so it needs no agent. Pack it once and install the file.

```sh
cd extensions/node && npm ci && npm pack
npm install ../monitor/extensions/node/monitor-node-0.1.0.tgz
```

`extensions/node/README.md` shows the few lines of code.

### Any service with a health report

A service that answers with `application/health+json` needs no code of the monitor. Add it to the configuration of the agent on its host.

```toml
server = "https://monitor.example.com"
host = "web-1"

[[applications]]
name = "shop"
token_env = "SHOP_TOKEN"

[[services]]
name = "Importer"
url = "http://127.0.0.1:8081/healthz"
```

```sh
docker run --detach --name monitor-agent --restart unless-stopped --network host --read-only \
  --env SHOP_TOKEN=YOUR_TOKEN --volume "$PWD/config.toml:/etc/monitor-agent/config.toml:ro" ghcr.io/OWNER/REPOSITORY-agent:stable
```

A service that the monitor can reach over the network needs no agent. Add a check of the type health report to its environment.

### Zabbix

Add an export under Settings, Exports. The interface then shows the token and the steps. This request proves that the summary is ready.

```sh
curl -H "Authorization: Bearer YOUR_EXPORT_TOKEN" https://monitor.example.com/export/zabbix
```

`docs/zabbix.md` describes the templates. The import into a Zabbix server is untested here.

## Mail through Microsoft 365

This page uses `.env`. The page Mail under System takes the same values, with the certificate and its key as PEM text.

With `MAIL_MAILER=graph` every message leaves through Microsoft Graph. The monitor signs in as an application, either with a client secret or with a certificate. The steps in Microsoft 365 are untested here.

1. In the Microsoft Entra admin center open App registrations and register an application for this directory only. It needs no redirect address. Note the tenant ID and the client ID.

2. Choose the mailbox that sends. A shared mailbox is enough. Then allow the application to use it in one of two ways.

   **Only this mailbox, recommended.** Do not add `Mail.Send` in Entra, because that permission covers every mailbox and adds to this one. Take the application ID and the object ID from Enterprise applications, and run this in Exchange Online PowerShell.

   ```powershell
   New-ServicePrincipal -AppId APPLICATION_ID -ObjectId OBJECT_ID -DisplayName "Monitor"
   New-ManagementScope -Name "Monitor mailbox" -RecipientRestrictionFilter "EmailAddresses -eq 'monitor@example.com'"
   New-ManagementRoleAssignment -App OBJECT_ID -Role "Application Mail.Send" -CustomResourceScope "Monitor mailbox"
   Test-ServicePrincipalAuthorization -Identity OBJECT_ID -Resource monitor@example.com
   ```

   The last command shows `InScope` as `True`. Exchange applies a change after 30 minutes to 2 hours.

   **Every mailbox.** Open API permissions of the application, add the application permission `Mail.Send` of Microsoft Graph and grant admin consent.

3. Create one credential under Certificates & secrets.

   - For a client secret, copy its value and not its ID.
   - For a certificate, create it on the host and upload `mail.crt`. The key stays with you.

   ```sh
   openssl req -x509 -newkey rsa:2048 -sha256 -days 365 -nodes -subj "/CN=monitor" -keyout mail.key -out mail.crt
   printf 'MAIL_GRAPH_CERTIFICATE=%s\nMAIL_GRAPH_CERTIFICATE_KEY=%s\n' "$(base64 < mail.crt | tr -d '\n')" "$(base64 < mail.key | tr -d '\n')" >> .env
   ```

4. Add the other settings to `.env`. With a client secret, `MAIL_GRAPH_CLIENT_SECRET` takes the place of the two certificate lines.

   ```sh
   MAIL_MAILER=graph
   MAIL_FROM_ADDRESS=monitor@example.com
   MAIL_GRAPH_TENANT=TENANT_ID
   MAIL_GRAPH_CLIENT_ID=CLIENT_ID
   ```

5. Apply the settings and send a test message.

   ```sh
   docker compose up --detach
   docker compose exec web php artisan monitor:mail you@example.com
   ```

| Setting | Meaning |
|---|---|
| `MAIL_GRAPH_TENANT` | ID or domain of the tenant |
| `MAIL_GRAPH_CLIENT_ID` | Client ID of the application |
| `MAIL_GRAPH_CLIENT_SECRET` | Value of the client secret, ignored when a certificate is set |
| `MAIL_GRAPH_CERTIFICATE` | Certificate as PEM or PFX, either base64 in one line or the path of a file |
| `MAIL_GRAPH_CERTIFICATE_KEY` | Private RSA key in the same two forms. Leave it empty when the certificate value holds the key as well |
| `MAIL_GRAPH_CERTIFICATE_PASSPHRASE` | Passphrase of the key or of the PFX |
| `MAIL_GRAPH_MAILBOX` | Mailbox that sends, `MAIL_FROM_ADDRESS` by default |
| `MAIL_GRAPH_SAVE_TO_SENT_ITEMS` | `true` keeps a copy in Sent Items, `false` is the default |
| `MAIL_GRAPH_LOGIN_URL` | Address for the sign in of a national cloud, such as `https://login.microsoftonline.us` |
| `MAIL_GRAPH_URL` | Address of Microsoft Graph in that cloud, such as `https://graph.microsoft.us` |

- A path leads to a file inside the container, so it needs a volume in the roles `web`, `worker` and `scheduler`, and the user 10001 has to be able to read it. The form in base64 needs neither.
- With Podman, a secret can hold the key. Store the base64 text with `podman secret create monitor-mail-key -` and add `Secret=monitor-mail-key,type=env,target=MAIL_GRAPH_CERTIFICATE_KEY` to the three units of the server.
- A message with its attachments may take up to 4 MB in the encoded form.
- Without a copy in Sent Items, Exchange writes the plain text version of a message itself. With a copy, the message arrives exactly as the monitor wrote it.
- The monitor warns its owners 21 days before the certificate ends. It cannot see the end of a client secret, so note that date yourself.

## Updates

The page Updates under System offers a new version, installs it with one button, or installs it on its own in the hours you choose. A small program on the host does the work, because the monitor itself has no access to containers. `monitor-setup change --updater on` turns it on.

| Command | Effect |
|---|---|
| `monitor-updater check` | Looks for a new version at once |
| `monitor-updater update` | Installs the newest version at once, or the one you name |
| `monitor-updater back` | Returns to the version before |
| `monitor-updater restore FILE` | Puts a backup in place of the database |
| `monitor-updater status` | Shows the versions, an open update and the backups |

These commands work while the updater is off as well. An update or a way back from the terminal does not appear among the runs of the page Updates. A version that `back` left is not installed again by the page until you name it with `monitor-updater update`.

These keys in `updater.env` can be changed by hand.

| Key | Default | Meaning |
|---|---|---|
| `IMAGE` | the image of the release with the tag `stable` | Server image with the tag to follow |
| `BACKUP_FOLDER` | `~/.local/share/monitor/backups` | Folder of the backups, best on another disk |
| `STATE_FOLDER` | `~/.local/state/monitor-updater` | Progress of an open update |
| `KEEPS_BACKUPS` | 5 | Backups kept by an update from the terminal. The page Updates sets it for all others |

An update changes images only. Run the command from the top of this page again when the notes of a release ask for new units or services. [Operations](operations.md#updates) explains the steps of an update and what happens when one fails.

### Images of a release

A release publishes `ghcr.io/OWNER/REPOSITORY-server` and `ghcr.io/OWNER/REPOSITORY-agent` with the path in small letters. The tags are the version, such as `1.2.3`, `1.2` and `1`, and `stable` for the newest release. A pre release has only its own version. The images are for amd64. A private registry needs `podman login ghcr.io` or `docker login ghcr.io` once for the same user.

The units and the Compose file always run the local tag `localhost/monitor-server:current`. A build of your own takes that place before the installation, and the program then leaves it there.

```sh
podman build --tag localhost/monitor-server:current .
```

A host without a connection to GitHub works with the files `install.sh` and `monitor-host.tar.gz` of the release in one folder. `bash install.sh` then uses the file beside it. The images still come from the registry.

## Backup

The database and the key are everything. Certificates are obtained again. Each update writes a backup of the database on its own. They stay on the same host, so copy them elsewhere.

```sh
podman exec monitor-database pg_dump --username monitor --format custom monitor > monitor.dump
docker compose --project-directory ~/.config/monitor exec -T database pg_dump --username monitor --format custom monitor > monitor.dump
```

The first line is for Podman and the second one for Docker Compose.

## Restore

```sh
monitor-updater restore ~/.local/share/monitor/backups/monitor-1.2.3-20270101-030005.dump
```

It reads the whole backup first and fills a second database while the monitor runs. Then it stops the monitor for a few seconds and exchanges the two. The former database stays under a name that starts with `monitor_before`, so nothing is gone when it was the wrong backup. Records that arrived after the backup are only in that former database.

On a new host bring the key first and install afterwards. With Podman, store it as the secret `monitor-app-key`.

```sh
read -rsp 'Key: ' key && printf '%s' "$key" | podman secret create monitor-app-key -
```

With Docker Compose, write the line `APP_KEY=` with the key into `~/.config/monitor/.env`. The installation keeps the key it finds. Then restore the backup with the command above.

## Sizing

Measured on one host with 12 processors.

| Part | Quiet | Busy |
|---|---|---|
| web | 25 MB after the start, 50 MB after the first pages | 130 MB with 16 clients at once |
| worker | 37 MB | 40 MB |
| scheduler | 3 MB between runs, 40 MB during them | 76 MB for a moment |
| PostgreSQL | 45 MB | 200 MB and more, it uses free memory as cache |
| agent | under 5 MB | under 15 MB |

- One batch of 25 MB, the largest one accepted, takes up to 384 MB in the web role for a few seconds. Memory returns with the following requests.
- One processor stores about 6000 records in a second and answers about 25 overviews in a second.
- An event takes about 0.8 kB on disk. With 400,000 events a day and 14 days of raw events, plan 6 GB for them and 20 GB in total.
- The days of events on the page Data under System, or `MONITOR_EVENT_DAYS`, are the first setting to change when the disk fills up.

| Setting of the web role | Default | Meaning |
|---|---|---|
| `MONITOR_WEB_THREADS` | 4 | Requests served at once from the start |
| `MONITOR_WEB_MAXIMUM_THREADS` | 12 | Requests served at once under load |
| `MONITOR_WEB_LOG_LEVEL` | `WARN` | Messages of the web server |

Open pages hold no request thread. 200 open streams took 13 MB in the web role.

## When something is wrong

| Question | Command |
|---|---|
| Is everything running? | `monitor-setup status` |
| Can it be repaired? | `monitor-setup install` |
| What does the server say? | `docker compose logs --tail 100 web worker scheduler` |
| Is the monitor healthy? | `docker compose exec web php -r 'echo file_get_contents("http://127.0.0.1:8081/healthz");'` |
| Does the agent reach the monitor? | `docker exec monitor-agent /monitor-agent check` |
| Does the Laravel application report? | `php artisan monitor:status` |

`docs/operations.md` explains how to notice that the monitor itself is down.

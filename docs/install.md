# Installation

From a Linux host with containers to the first alert in about ten minutes. Building the images takes the largest part of that time.

Commands marked as untested have not been run by the authors of this page. The others were run on Podman 5.8, where Docker Compose 5.8 used its Docker compatible socket. Docker Engine itself is untested.

## What you need

- A Linux host with 1 GB of free memory and two processors. [Sizing](#sizing) has the details.
- Git, and either Docker with Compose or Podman 5 with systemd.

Install Docker on Debian or Ubuntu with its own script. This command is untested.

```sh
curl -fsSL https://get.docker.com | sudo sh
```

## Install with Docker Compose

1. Clone the repository as `README.md` shows and enter its folder.

2. Create the settings and two secrets.

   ```sh
   cp packaging/server.env.example .env
   printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\n' "$(head -c 32 /dev/urandom | base64)" "$(head -c 24 /dev/urandom | base64 | tr -d '/+=')" >> .env
   chmod 600 .env
   ```

   `APP_KEY` encrypts the secrets in the database. A backup without it cannot be used in full, so keep a copy of `.env` in a safe place.

3. Choose how browsers reach the monitor. [Addresses and TLS](#addresses-and-tls) shows the two ways for production. For a first look on a trusted network, open port 8080 without encryption by changing two lines in `.env`.

   ```sh
   APP_URL=http://192.0.2.10:8080
   MONITOR_HTTP=8080
   ```

4. Build and start.

   ```sh
   docker compose build
   docker compose up --detach --wait
   ```

5. Open the address in a browser and fill in the form that creates the first owner. Do it right after the start, because the form is open to everyone until an owner exists. The terminal can do the same.

   ```sh
   docker compose exec web php artisan monitor:install
   ```

Every role applies missing database migrations when it starts. A lock in the database lets only one of them do it.

## Settings of the installation

The person who creates the first workspace is an administrator and finds the settings of the whole installation under System. They cover the name and address, mail, a directory, single sign on, security, the storage of data and alerting. Every page can be tested before it is saved.

- A value from `.env` is the starting value. A page saved in the interface wins over it, and the page offers a way back to the values of the server.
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
   curl -X POST http://127.0.0.1:8080/api/v1/ingest/heartbeat \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Content-Type: application/json" \
     -d '{"service":"Importer","expectedEverySeconds":60}'
   ```

6. Wait. The promise is broken, so an alert arrives after four to six minutes.
7. Send the heartbeat again. The recovery arrives within two minutes.

## Addresses and TLS

### The monitor obtains the certificate itself

The name has to lead to this host, and ports 80 and 443 have to be reachable from the internet. Remove `APP_URL` from `.env` and set these lines.

```sh
MONITOR_DOMAIN=monitor.example.com
MONITOR_HTTP=80
MONITOR_HTTPS=443
```

The certificate and its renewal are automatic, and plain HTTP leads to HTTPS. The certificate stays in the volume `certificates`. A public certificate is untested here. The same setup is tested with a local certificate for the domain `monitor.localhost`.

### Behind your own reverse proxy

Keep the port on the loopback address and let the proxy handle TLS.

```sh
APP_URL=https://monitor.example.com
MONITOR_HTTP=127.0.0.1:8080
MONITOR_TRUSTED_PROXIES=*
```

`*` trusts every sender of `X-Forwarded-` headers. This is safe only while the port is bound to `127.0.0.1`. Name the addresses of the proxies when they run on another host.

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

## Install with Podman and systemd

The units in `packaging/quadlet` run without root. They need Podman 5.

1. Build the image, and create the two secrets.

   ```sh
   podman build --tag monitor-server .
   printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" | podman secret create monitor-app-key -
   head -c 24 /dev/urandom | base64 | tr -d '/+=\n' | podman secret create monitor-database-password -
   ```

   Print the key once and store it with your backups.

   ```sh
   podman secret inspect --showsecret --format '{{.SecretData}}' monitor-app-key
   ```

2. Install the units and the settings.

   ```sh
   mkdir -p ~/.config/containers/systemd/monitor ~/.config/monitor
   cp packaging/quadlet/* ~/.config/containers/systemd/monitor/
   cp packaging/server.env.example ~/.config/monitor/server.env
   ```

   `server.env` holds the same settings as `.env`, without the two secrets. `MONITOR_HTTP` and `MONITOR_HTTPS` have no effect here. Change `PublishPort` in `monitor-web.container` instead, for example to `80:8080` and `443:8443`. Ports below 1024 need `net.ipv4.ip_unprivileged_port_start=80` in `/etc/sysctl.d`, which is untested.

3. Start everything, and keep it running after you sign out.

   ```sh
   sudo loginctl enable-linger "$USER"
   systemctl --user daemon-reload
   systemctl --user start monitor-web monitor-worker monitor-scheduler
   podman exec -it monitor-web php artisan monitor:install
   ```

The sections below use Docker Compose. With Podman, `podman exec monitor-web` takes the place of `docker compose exec web`, and `systemctl --user restart monitor-web monitor-worker monitor-scheduler` takes the place of `docker compose up --detach`.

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

## Connect an application

Create a project and an environment in the interface. The environment shows its token once. The address in the examples is `https://monitor.example.com`.

### Agent

The agent runs beside your applications. Build its image from the folder `agent`, or take the program out of the image and run it with the systemd unit in `agent/packaging`.

```sh
docker build --file agent/packaging/Containerfile --tag monitor-agent agent
docker run --detach --name monitor-agent --restart unless-stopped --network host --read-only \
  --env MONITOR_SERVER=https://monitor.example.com --env MONITOR_TOKEN=YOUR_TOKEN monitor-agent
docker exec monitor-agent /monitor-agent check
```

When the application runs on the host of the monitor, set `MONITOR_AGENT_TOKEN` in `.env` and start the agent of the Compose file.

```sh
docker compose --profile agent up --detach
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
  --env SHOP_TOKEN=YOUR_TOKEN --volume "$PWD/config.toml:/etc/monitor-agent/config.toml:ro" monitor-agent
```

A service that the monitor can reach over the network needs no agent. Add a check of the type health report to its environment.

### Zabbix

Add an export under Settings, Exports. The interface then shows the token and the steps. This request proves that the summary is ready.

```sh
curl -H "Authorization: Bearer YOUR_EXPORT_TOKEN" https://monitor.example.com/export/zabbix
```

`docs/zabbix.md` describes the templates. The import into a Zabbix server is untested here.

## Update

Make a backup first, because a newer version may change the database.

```sh
git pull
docker compose build --pull
docker compose up --detach --wait
```

With Podman, copy the units of `packaging/quadlet` again as well. The agents keep their records while the server restarts. To return to an older version, check out that version, build it and restore the backup.

## Backup

The database and `.env` are everything. Certificates are obtained again.

```sh
docker compose exec -T database pg_dump --username monitor --format custom monitor > monitor.dump
```

Copy `monitor.dump` and `.env` to another host.

## Restore

On a new host clone the repository, build the images and put `.env` in place. The database has to be empty or replaceable, because the restore overwrites it.

```sh
docker compose stop web worker scheduler
docker compose up --detach --wait database
docker compose exec -T database pg_restore --username monitor --dbname monitor --clean --if-exists --no-owner --single-transaction < monitor.dump
docker compose up --detach --wait
```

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
| Is everything running? | `docker compose ps` |
| What does the server say? | `docker compose logs --tail 100 web worker scheduler` |
| Is the monitor healthy? | `docker compose exec web php -r 'echo file_get_contents("http://127.0.0.1:8081/healthz");'` |
| Does the agent reach the monitor? | `docker exec monitor-agent /monitor-agent check` |
| Does the Laravel application report? | `php artisan monitor:status` |

`docs/operations.md` explains how to notice that the monitor itself is down.

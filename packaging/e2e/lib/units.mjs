import { randomBytes } from 'node:crypto';
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { onHost, writeFiles } from './host.mjs';
import { pause, waitFor } from './report.mjs';

const PACKAGING = fileURLToPath(new URL('../../', import.meta.url));
const REGISTRY_IMAGE = 'docker.io/library/registry:2';
const NODE_IMAGE = 'docker.io/library/node:24-alpine';
const LOWEST_PORT = 20_000;
const PORTS = 10_000;

function read(path) {
    return readFileSync(PACKAGING + path, 'utf8');
}

export class UnitInstallation {
    name = `monitor-proof-${randomBytes(3).toString('hex')}`;
    port = LOWEST_PORT + (randomBytes(2).readUInt16BE() % PORTS);
    registryPort = this.port + PORTS;
    agentPort = this.port + 2 * PORTS;
    setupCode = randomBytes(32).toString('base64url');
    home = '';

    get folder() {
        return `${this.home}/.cache/${this.name}`;
    }

    get repository() {
        return `127.0.0.1:${this.registryPort}/proof/${this.name}-server`;
    }

    get url() {
        return `http://127.0.0.1:${this.port}`;
    }

    get updaterEnvironment() {
        return `MONITOR_UPDATER_CONFIG=${this.folder}/updater.env CONTAINERS_REGISTRIES_CONF=${this.folder}/registries.conf`;
    }

    async startRegistry() {
        this.home = (await onHost('echo "$HOME"')).stdout;
        await onHost(`podman run --detach --name ${this.name}-registry --publish 127.0.0.1:${this.registryPort}:5000 ${REGISTRY_IMAGE}`);
    }

    async publish(image, version) {
        for (const tag of [version, 'stable']) {
            await onHost(`podman push --quiet --retry 5 --retry-delay 1s --tls-verify=false ${image} docker://${this.repository}:${tag}`);
        }
    }

    async install(image) {
        const units = Object.fromEntries(readdirSync(`${PACKAGING}quadlet`).map((file) => [
            `quadlet/${this.#rename(file)}`, this.#rename(read(`quadlet/${file}`)),
        ]));
        const service = read('updater/monitor-updater.service')
            .replace(/^ExecStart=.*$/m, `ExecStart=${this.folder}/bin/monitor-updater run\nEnvironment=${this.updaterEnvironment} PATH=${this.folder}/tools:/usr/local/bin:/usr/bin:/bin`);
        await writeFiles(this.folder, {
            ...units,
            [`units/${this.name}-updater.service`]: service,
            [`units/${this.name}-updater.timer`]: read('updater/monitor-updater.timer'),
            [`units/${this.name}-web.socket`]: units[`quadlet/${this.name}-web.socket`],
            'bin/monitor-updater': read('updater/monitor-updater'),
            'server.env': `APP_URL=${this.url}\nMAIL_MAILER=log\nMONITOR_SETUP_CODE=${this.setupCode}\nMONITOR_INGEST_REQUESTS_PER_MINUTE=6000\n`,
            'registries.conf': `[[registry]]\nlocation = "127.0.0.1:${this.registryPort}"\ninsecure = true\n`,
            'updater.env': `ENGINE=quadlet\nNAME=${this.name}\nIMAGE=${this.repository}:stable\nPORT=${this.port}\nBACKUP_FOLDER=${this.folder}/backups\nSTATE_FOLDER=${this.folder}/state\n`,
        });
        await onHost(`set -e
cd ${this.folder}
rm quadlet/${this.name}-web.socket
mkdir -p out ~/.config/containers/systemd "$XDG_RUNTIME_DIR/systemd/user"
chmod 0777 out
chmod 0755 bin/monitor-updater
ln -s ${this.folder}/quadlet ~/.config/containers/systemd/${this.name}
cp units/* "$XDG_RUNTIME_DIR/systemd/user/"
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" | podman secret create ${this.name}-app-key - > /dev/null
head -c 24 /dev/urandom | base64 | tr -d '/+=\\n' | podman secret create ${this.name}-database-password - > /dev/null
podman tag ${image} localhost/${this.name}-server:current
systemctl --user daemon-reload
systemctl --user start ${this.name}-web ${this.name}-worker ${this.name}-scheduler`);
        await waitFor('The start of the web role', 90, async () => (await this.request('GET', '/up')).status === 200);
    }

    async startSenders(agentImage, token) {
        const { stdout } = await this.exec('web', `php -r 'echo substr(hash("xxh128", "${token}"), 0, 7);'`);
        await writeFiles(this.folder, { 'senders.mjs': read('e2e/senders.mjs') });
        await onHost(`set -e
podman run --detach --name ${this.name}-agent --network host --read-only --cap-drop all --env MONITOR_SERVER=${this.url} --env MONITOR_TOKEN=${token} \\
    --env MONITOR_HOST=proof --env MONITOR_LISTEN=127.0.0.1:${this.agentPort} ${agentImage}
sleep 1
podman run --detach --name ${this.name}-senders --network host --volume ${this.folder}/senders.mjs:/senders.mjs:ro --volume ${this.folder}/out:/out \\
    --env SERVER=${this.url} --env AGENT_PORT=${this.agentPort} --env TOKEN=${token} --env TOKEN_HASH=${stdout} ${NODE_IMAGE} node /senders.mjs`);
    }

    async stopSenders() {
        const { stdout } = await onHost(`podman stop --time 90 ${this.name}-senders > /dev/null; podman logs ${this.name}-senders | tail -n 1; cat ${this.folder}/out/failures 2>/dev/null | head -n 20`);
        const [summary, ...failures] = stdout.split('\n');

        return { ...JSON.parse(summary), failures };
    }

    async request(method, path, headers = {}, body = undefined) {
        const response = await fetch(this.url + path, { method, headers, body, redirect: 'manual', signal: AbortSignal.timeout(30_000) });

        return { status: response.status, body: await response.text() };
    }

    exec(role, command) {
        return onHost(`podman exec ${this.name}-${role} ${command}`);
    }

    async query(sql, database = 'monitor') {
        const { stdout } = await onHost(`podman exec -i ${this.name}-database psql --username monitor --dbname ${database} --no-align --tuples-only <<'SQL'\n${sql}\nSQL`);

        return stdout;
    }

    updater(command) {
        return onHost(`${this.updaterEnvironment} ${this.folder}/bin/monitor-updater ${command} 2>&1`, { isAllowedToFail: true });
    }

    systemctl(command) {
        return onHost(`systemctl --user ${command}`);
    }

    async updaterLog() {
        return (await onHost(`journalctl --user --unit ${this.name}-updater.service --output short-iso-precise --no-pager`)).stdout;
    }

    async remove() {
        if (this.home === '') {
            return;
        }

        const { name } = this;
        await onHost(`
systemctl --user stop ${name}-updater.timer ${name}-updater.service ${name}-web.socket ${name}-task@web ${name}-task@migrate ${name}-web ${name}-worker ${name}-scheduler ${name}-database ${name}-network
podman rm --force --time 2 --volumes ${name}-registry ${name}-agent ${name}-senders
rm ~/.config/containers/systemd/${name} "$XDG_RUNTIME_DIR/systemd/user/${name}-updater.service" "$XDG_RUNTIME_DIR/systemd/user/${name}-updater.timer" "$XDG_RUNTIME_DIR/systemd/user/${name}-web.socket"
systemctl --user daemon-reload
podman volume rm ${name}-database ${name}-certificates
podman network rm ${name}
podman secret rm ${name}-app-key ${name}-database-password
podman image rm localhost/${name}-server:current localhost/${name}-server:previous localhost/${name}-server:candidate ${this.repository}:stable
rm -r ${this.home}/.cache/${name}`, { isAllowedToFail: true });
        await pause(500);
    }

    #rename(text) {
        return text
            .replaceAll(/\bmonitor-/g, `${this.name}-`)
            .replaceAll('127.0.0.1:8080', `127.0.0.1:${this.port}`)
            .replaceAll('NetworkName=monitor\n', `NetworkName=${this.name}\n`)
            .replaceAll('monitor.network', `${this.name}.network`)
            .replaceAll('%h/.config/monitor/server.env', `${this.folder}/server.env`);
    }
}

import { execFile, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { podman, publishedPort, tryPodman } from './containers.mjs';
import { waitFor } from './report.mjs';

const run = promisify(execFile);
const REPOSITORY = fileURLToPath(new URL('../../../', import.meta.url));
const HOST_IMAGE = 'localhost/monitor-setup-host:latest';
const REGISTRY_IMAGE = 'docker.io/library/registry:2';
const DATABASE_IMAGE = 'docker.io/library/postgres:18-alpine';
const IMAGES = '127.0.0.1:5000/proof/monitor';
const FILES = 'http://127.0.0.1:8900';
const WEB_PORT = 8090;

function runAs(user, name, script, environment = {}) {
    return new Promise((resolve, reject) => {
        const home = user === 'root' ? '/root' : '/home/person';
        const child = spawn('podman', [
            'exec', '--interactive', '--user', user, '--workdir', home, '--env', `HOME=${home}`, '--env', 'LANG=sk_SK.UTF-8', '--env', `USER=${user}`,
            '--env', `PATH=${home}/.local/bin:/usr/local/bin:/usr/bin:/bin`, ...(user === 'root' ? [] : ['--env', 'XDG_RUNTIME_DIR=/run/user/2000']),
            ...Object.entries(environment).flatMap(([key, value]) => ['--env', `${key}=${value}`]), name, 'bash', '-s',
        ], { stdio: ['pipe', 'pipe', 'pipe'] });
        let output = '';
        const collect = (chunk) => {
            output += chunk;
        };
        child.stdout.on('data', collect);
        child.stderr.on('data', collect);
        child.on('error', reject);
        child.on('close', (status) => resolve({ status, output: output.trim() }));
        child.stdin.end(script);
    });
}

export async function buildHost() {
    await podman('build', '--quiet', '--tag', HOST_IMAGE, `${REPOSITORY}packaging/e2e/host`);
}

export class SetupHost {
    name;
    #registryPort = 0;

    constructor(purpose, environment) {
        this.environment = environment;
        this.name = `monitor-setup-proof-${purpose}-${randomBytes(3).toString('hex')}`;
    }

    async start() {
        await podman('run', '--detach', '--name', this.name, '--hostname', 'monitor-host', '--privileged', '--systemd', 'always', '--volume', '/home/person/.local/share/containers', '--publish', '127.0.0.1::5000', '--publish', `127.0.0.1::${WEB_PORT}`, HOST_IMAGE);
        await podman('run', '--detach', '--name', `${this.name}-registry`, '--network', `container:${this.name}`, REGISTRY_IMAGE);
        this.#registryPort = await publishedPort(this.name, 5000);
        await this.asRoot('chown person: /home/person/.local /home/person/.local/share /home/person/.local/share/containers');
        await waitFor('The session of the user', 60, async () => (await this.try('systemctl --user show-environment')).status === 0);
        await this.push(DATABASE_IMAGE, 'library/postgres:18-alpine');
        await this.do('mkdir -p ~/files && (setsid python3 -m http.server 8900 --bind 127.0.0.1 --directory ~/files > /dev/null 2>&1 &)');
    }

    async push(image, path) {
        await podman('push', '--quiet', '--retry', '5', '--tls-verify=false', image, `docker://127.0.0.1:${this.#registryPort}/${path}`);
    }

    async publish(serverImage, agentImage, version) {
        await Promise.all([version, 'stable'].flatMap((tag) => [
            this.push(serverImage, `proof/monitor-server:${tag}`),
            this.push(agentImage, `proof/monitor-agent:${tag}`),
        ]));
        await this.asRoot('mkdir -p /srv/source/packaging');
        await podman('cp', `${REPOSITORY}packaging/.`, `${this.name}:/srv/source/packaging`);
        await podman('cp', `${REPOSITORY}compose.yaml`, `${this.name}:/srv/source/compose.yaml`);
        await this.asRoot('chmod -R a+rX /srv/source');
        await this.do(`bash /srv/source/packaging/setup/assemble.sh ${version} ${IMAGES} ${FILES} ~/files`);
    }

    async bringSourceOf(tag) {
        const folder = await mkdtemp(join(tmpdir(), 'monitor-source-'));

        try {
            await run('git', ['-C', REPOSITORY, 'archive', '--output', join(folder, 'source.tar'), tag, 'packaging', 'compose.yaml']);
            await podman('cp', join(folder, 'source.tar'), `${this.name}:/srv/source.tar`);
        } finally {
            await rm(folder, { recursive: true });
        }

        await this.asRoot('chmod a+r /srv/source.tar');
        await this.do('mkdir -p ~/monitor && tar xf /srv/source.tar -C ~/monitor');
    }

    asRoot(script) {
        return runAs('root', this.name, script);
    }

    try(script) {
        return runAs('person', this.name, script, this.environment);
    }

    async do(script) {
        const answer = await this.try(`set -e\n${script}`);

        if (answer.status !== 0) {
            throw new Error(`The host answered ${answer.status}: ${answer.output.slice(-900)}`);
        }

        return answer.output;
    }

    install(options = '--yes', prefix = '') {
        return this.try(`${prefix} bash -c 'curl -fsSL ${FILES}/install.sh | bash -s -- ${options}'`);
    }

    setup(command) {
        return this.try(`monitor-setup ${command}`);
    }

    inTerminal(answers, command) {
        return this.try(`TERM=xterm python3 /usr/local/lib/terminal.py '${answers}' ${command} < /dev/null`);
    }

    async webUrl() {
        return `http://127.0.0.1:${await publishedPort(this.name, WEB_PORT)}`;
    }

    async remove() {
        await tryPodman('rm', '--force', '--volumes', '--time', '3', `${this.name}-registry`);
        await tryPodman('rm', '--force', '--volumes', '--time', '10', this.name);
    }
}

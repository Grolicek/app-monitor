import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { podman, publishedPort, tryPodman } from './containers.mjs';
import { waitFor } from './report.mjs';

const RECEIVER = fileURLToPath(new URL('../receiver.mjs', import.meta.url));
const ROLES = ['web', 'worker', 'scheduler'];
const LOCAL_ONLY = '127.0.0.1::';

export class Installation {
    webhookSecret = randomBytes(24).toString('hex');
    setupCode = randomBytes(32).toString('base64url');
    #prefix = `monitor-e2e-${randomBytes(3).toString('hex')}`;
    #images;
    #databasePassword = randomBytes(16).toString('hex');
    #key = `base64:${randomBytes(32).toString('base64')}`;

    constructor(images) {
        this.#images = images;
    }

    name(part) {
        return `${this.#prefix}-${part}`;
    }

    async startServer() {
        await podman('network', 'create', this.#prefix);
        await this.#start('database', [
            '--env', 'POSTGRES_USER=monitor', '--env', 'POSTGRES_DB=monitor', '--env', `POSTGRES_PASSWORD=${this.#databasePassword}`,
            '--tmpfs', '/var/lib/postgresql', this.#images.database,
        ]);
        await this.#start('receiver', [
            '--publish', `${LOCAL_ONLY}9000`, '--env', `WEBHOOK_SECRET=${this.webhookSecret}`,
            '--volume', `${RECEIVER}:/receiver.mjs:ro`, this.#images.node, 'node', '/receiver.mjs',
        ]);
        await Promise.all(ROLES.map((role) => this.#start(role, [
            ...(role === 'web' ? ['--publish', `${LOCAL_ONLY}8080`] : []),
            '--read-only', '--cap-drop', 'all', '--security-opt', 'no-new-privileges', '--env', `APP_KEY=${this.#key}`,
            '--env', 'APP_URL=http://web:8080', '--env', `MONITOR_SETUP_CODE=${this.setupCode}`, '--env', 'MONITOR_LIVE_HUB=http://web:8082/.well-known/mercure', '--env', 'DB_HOST=database', '--env', 'DB_DATABASE=monitor',
            '--env', 'DB_USERNAME=monitor', '--env', `DB_PASSWORD=${this.#databasePassword}`,
            this.#images.server, role,
        ])));
        await waitFor('The start of the web role', 120, async () => (await fetch(`${await this.webUrl()}/up`)).ok);
    }

    async startApplication(token) {
        const settings = [
            '--env', 'MONITOR_URL=http://web:8080', '--env', `MONITOR_TOKEN=${token}`, '--env', 'DB_HOST=database',
            '--env', 'DB_DATABASE=application', '--env', 'DB_USERNAME=monitor', '--env', `DB_PASSWORD=${this.#databasePassword}`,
        ];
        const artisan = ['php', 'artisan'];

        await this.query('create database application');
        await podman('pod', 'create', '--name', this.name('host'), '--network', this.#prefix);
        await podman('run', '--rm', '--pod', this.name('host'), ...settings, this.#images.application, ...artisan, 'migrate', '--force');
        await this.#startOnHost('agent', [
            '--read-only', '--cap-drop', 'all', '--env', 'MONITOR_SERVER=http://web:8080', '--env', `MONITOR_TOKEN=${token}`,
            '--env', 'MONITOR_HOST=e2e-host', this.#images.agent,
        ]);
        await this.#startOnHost('application', [...settings, this.#images.application]);
        await this.#startOnHost('application-worker', [...settings, this.#images.application, ...artisan, 'queue:work', '--sleep=1']);
        await this.#startOnHost('application-scheduler', [...settings, this.#images.application, ...artisan, 'schedule:work']);
        await waitFor('The start of the application', 60, async () => (await this.visit('/up')) === 200);
    }

    async webUrl() {
        return `http://127.0.0.1:${await publishedPort(this.name('web'), 8080)}`;
    }

    async visit(path) {
        const { stdout } = await tryPodman('exec', this.name('application'), 'curl', '--silent', '--output', '/dev/null', '--write-out', '%{http_code}', `http://127.0.0.1:8000${path}`);

        return Number(stdout);
    }

    async visitRange(pattern, perMinute = 3000) {
        await podman('exec', this.name('application'), 'curl', '--silent', '--output', '/dev/null', '--rate', `${perMinute}/m`, `http://127.0.0.1:8000${pattern}`);
    }

    async deliveries() {
        const port = await publishedPort(this.name('receiver'), 9000);

        return (await fetch(`http://127.0.0.1:${port}/`)).json();
    }

    async query(sql) {
        const { stdout } = await podman('exec', this.name('database'), 'psql', '--username', 'monitor', '--no-align', '--tuples-only', '--command', sql);

        return stdout;
    }

    async remove() {
        await tryPodman('pod', 'rm', '--force', '--time', '2', this.name('host'));
        await tryPodman('rm', '--force', '--volumes', '--time', '2', ...[...ROLES, 'database', 'receiver'].map((part) => this.name(part)));
        await tryPodman('network', 'rm', '--force', this.#prefix);
    }

    async #start(role, parameters) {
        await podman('run', '--detach', '--name', this.name(role), '--network', this.#prefix, '--network-alias', role, ...parameters);
    }

    async #startOnHost(role, parameters) {
        await podman('run', '--detach', '--name', this.name(role), '--pod', this.name('host'), ...parameters);
    }
}

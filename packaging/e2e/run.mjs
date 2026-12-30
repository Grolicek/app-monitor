import { fileURLToPath } from 'node:url';
import { Browser } from './lib/browser.mjs';
import { memoryOf, podman } from './lib/containers.mjs';
import { Installation } from './lib/installation.mjs';
import { LiveStream } from './lib/live.mjs';
import { assert, finish, pause, requiredStep, say, step, waitFor } from './lib/report.mjs';

const REPOSITORY = fileURLToPath(new URL('../../', import.meta.url));
const IMAGES = {
    server: process.env.SERVER_IMAGE ?? 'monitor-e2e-server',
    agent: process.env.AGENT_IMAGE ?? 'monitor-e2e-agent',
    application: process.env.APPLICATION_IMAGE ?? 'monitor-e2e-application',
    database: 'docker.io/library/postgres:18-alpine',
    node: 'docker.io/library/node:24-alpine',
};
const LIMITS = {
    silence_minutes: 1,
    queue_warning_seconds: 20,
    queue_critical_seconds: 40,
    task_late_minutes: 1,
    task_critical_failures: 1,
    health_warning_minutes: 1,
    health_critical_minutes: 1,
};
const OWNER = { workspaceName: 'Proof', name: 'Owner', email: 'owner@example.com', password: 'correct-horse-battery-9' };
const FAILURES = 300;
const TICKS = 240;
const TICKS_PER_MINUTE = 240;
const OUTAGE_SECONDS = 60;
const SETTLE_SECONDS = 75;

async function build() {
    await podman('build', '--tag', IMAGES.server, REPOSITORY);
    await podman('build', '--tag', IMAGES.agent, '--file', `${REPOSITORY}agent/packaging/Containerfile`, `${REPOSITORY}agent`);
    await podman('build', '--tag', IMAGES.application, '--file', `${REPOSITORY}packaging/e2e/application/Containerfile`, REPOSITORY);
}

async function prove(installation) {
    let browser;
    let workspace;
    let environment;
    let exportToken;

    const problems = (query = 'state=all') => browser.expect('GET', `${workspace}/problems?${query}`);
    const problemOf = (kind, isWanted = () => true) => async () => (await problems()).find((problem) => problem.kind === kind && isWanted(problem));
    const deliveriesOf = async (id) => (await installation.deliveries()).filter((delivery) => delivery.body.problem?.id === id);
    const reasonsOf = async (id) => (await deliveriesOf(id)).map((delivery) => delivery.body.event);

    await requiredStep('The server starts with a read only root and no capabilities', async () => {
        await installation.startServer();
        browser = new Browser(await installation.webUrl());

        return `${await installation.query('select count(*) from migrations')} migrations ran once for three roles`;
    });

    await requiredStep('The first owner is set up once', async () => {
        const session = await browser.expect('GET', '/api/v1/session');
        assert(session.setupRequired, 'The setup was not offered');
        const withoutCode = await browser.request('POST', '/api/v1/setup', { ...OWNER, password_confirmation: OWNER.password });
        assert(withoutCode.status === 403, `A setup without the code answered ${withoutCode.status}`);
        await browser.createOwner(OWNER, installation.setupCode);
        const signedIn = await browser.expect('GET', '/api/v1/session');
        workspace = `/api/v1/workspaces/${signedIn.workspaces[0].slug}`;
        const stranger = new Browser(await installation.webUrl());
        await stranger.expect('GET', '/api/v1/session');
        const second = await stranger.request('POST', '/api/v1/setup', { ...OWNER, password_confirmation: OWNER.password });
        assert(second.status === 404, `A second setup answered ${second.status}`);

        return `${signedIn.user.email} is ${signedIn.workspaces[0].role}, a second setup answers ${second.status}`;
    });

    await requiredStep('A project, a webhook channel and an export are created', async () => {
        const project = await browser.expect('POST', `${workspace}/projects`, { name: 'Shop', platform: 'laravel', observeOnly: false });
        environment = await browser.expect('POST', `${workspace}/projects/${project.slug}/environments`, { name: 'Production', isProduction: true });
        await browser.expect('PATCH', `${workspace}/environments/${environment.environmentId}`, { limits: LIMITS });
        const channel = await browser.expect('POST', `${workspace}/channels`, {
            type: 'webhook', name: 'Receiver', minimumSeverity: 'critical', config: { url: 'http://receiver:9000/', secret: installation.webhookSecret },
        });
        await browser.expect('POST', `${workspace}/channels/${channel.id}/test`);
        exportToken = (await browser.expect('POST', `${workspace}/exports`, { type: 'zabbix', name: 'Zabbix', config: { includeServices: true, includeQueues: true, includeRequests: true } })).token;
        const [test] = await installation.deliveries();
        assert(test?.isSigned, 'The test message did not arrive with a valid signature');

        return 'The test message arrived with a valid signature';
    });

    await step('An open page hears of an event within a second and a stranger hears nothing', async () => {
        const baseUrl = await installation.webUrl();
        await browser.expect('POST', '/api/v1/live');
        const stream = new LiveStream();
        const stranger = new LiveStream();
        const statuses = [await stream.open(baseUrl, browser.cookie('monitor_live')), await stranger.open(baseUrl)];
        assert(statuses.join() === '200,401', `The streams answered ${statuses.join(' and ')}`);

        const sentAt = performance.now();
        const answer = await fetch(`${baseUrl}/api/v1/ingest/events`, {
            method: 'POST',
            headers: { Authorization: `Bearer ${environment.token}`, 'Content-Type': 'application/json' },
            body: JSON.stringify({ events: [{ type: 'log', name: 'Live proof', occurredAt: new Date().toISOString() }] }),
        });
        assert(answer.ok, `The event answered ${answer.status}`);
        await pause(1000);
        stream.close();
        const signal = stream.signals.find((found) => found.parts.includes('traffic'));
        assert(signal !== undefined, 'No signal arrived');

        return `The signal arrived after ${Math.round(signal.receivedAt - sentAt)} ms`;
    });

    await step('Limited people hear and open only their own project', async () => {
        const baseUrl = await installation.webUrl();
        const other = await browser.expect('POST', `${workspace}/projects`, { name: 'Hidden', platform: 'other', observeOnly: true });
        const projects = await browser.expect('GET', `${workspace}/projects`);
        const join = async (name, projectId) => {
            const invited = await browser.expect('POST', `${workspace}/members`, {
                name, email: `${name.toLowerCase()}@example.com`, role: 'member', projectIds: [projectId],
            });
            const link = new URL(invited.inviteUrl);
            const person = new Browser(baseUrl);
            await person.expect('GET', '/api/v1/session');
            await person.expect('POST', `/api/v1${link.pathname}${link.search}`, { name, password: OWNER.password, password_confirmation: OWNER.password });
            await person.expect('GET', '/api/v1/session');
            await person.expect('POST', '/api/v1/live');
            const stream = new LiveStream();
            const status = await stream.open(baseUrl, person.cookie('monitor_live'));
            assert(status === 200, `The stream of ${name} answered ${status}`);

            return { person, stream };
        };
        const insider = await join('Insider', projects.find((project) => project.name === 'Shop').id);
        const outsider = await join('Outsider', projects.find((project) => project.name === 'Hidden').id);
        const answer = await fetch(`${baseUrl}/api/v1/ingest/events`, {
            method: 'POST',
            headers: { Authorization: `Bearer ${environment.token}`, 'Content-Type': 'application/json' },
            body: JSON.stringify({ events: [{ type: 'log', name: 'Access proof', occurredAt: new Date().toISOString() }] }),
        });
        assert(answer.ok, `The event answered ${answer.status}`);
        await pause(2500);
        const heard = [insider, outsider].map(({ stream }) => stream.signals.filter((signal) => signal.environment === environment.environmentId).length);
        const opened = await Promise.all([insider, outsider].map(async ({ person }) => (await person.request('GET', `${workspace}/environments/${environment.environmentId}`)).status));
        [insider, outsider].forEach(({ stream }) => stream.close());
        await browser.expect('DELETE', `${workspace}/projects/${other.slug}`);
        assert(heard[0] > 0 && heard[1] === 0, `The signals were ${heard.join(' and ')}`);
        assert(opened.join() === '200,404', `The environment answered ${opened.join(' and ')}`);

        return 'The insider heard the event and the outsider got nothing but 404';
    });

    await requiredStep('The application connects through the agent', async () => {
        await installation.startApplication(environment.token);
        const { stdout } = await podman('exec', installation.name('application'), 'php', 'artisan', 'monitor:install', '--no-interaction', '--no-ansi');

        return stdout.split('\n').map((line) => line.trim()).filter(Boolean).at(-1);
    });

    await step('An exception and a failed job become problems', async () => {
        assert((await installation.visit('/orders/17')) === 500, 'The broken page did not fail');
        assert((await installation.visit('/imports/1')) === 200, 'The job was not queued');
        const exception = await waitFor('The problem of the exception', 150, problemOf('exception', (problem) => problem.title.includes('DomainException')));
        const job = await waitFor('The problem of the job', 150, problemOf('failed_job'));

        return `"${exception.title}" is ${exception.severity}, "${job.title}" is ${job.severity}`;
    });

    const alertsAfter = async (known) => (await installation.deliveries())
        .slice(known)
        .map((delivery) => `${delivery.body.event} "${delivery.body.title}"`);

    await step(`${FAILURES} broken pages send one webhook`, async () => {
        const known = (await installation.deliveries()).length;
        await installation.visitRange(`/orders/17?attempt=[1-${FAILURES}]`);
        const problem = await waitFor(`${FAILURES + 1} counted failures`, 180, problemOf('exception', (found) => found.title.includes('DomainException') && found.occurrences >= FAILURES + 1));
        await waitFor('The webhook', 90, async () => (await reasonsOf(problem.id)).length > 0);
        await pause(SETTLE_SECONDS * 1000);
        const alerts = await alertsAfter(known);
        assert(alerts.length === 1, `${problem.occurrences} failures sent ${alerts.join(' and ')}`);

        return `${problem.occurrences} failures sent ${alerts[0]}`;
    });

    await step(`${FAILURES} failed jobs send one webhook`, async () => {
        const known = (await installation.deliveries()).length;
        await installation.visit(`/imports/${FAILURES}`);
        const problem = await waitFor(`${FAILURES + 1} counted failures`, 240, problemOf('failed_job', (found) => found.occurrences >= FAILURES + 1));
        await waitFor('The webhook', 90, async () => (await installation.deliveries()).length > known);
        await pause(SETTLE_SECONDS * 1000);
        const alerts = await alertsAfter(known);
        assert(alerts.length === 1, `${problem.occurrences} failures sent ${alerts.join(' and ')}`);

        return `${problem.occurrences} failures sent ${alerts[0]}`;
    });

    await step('A stopped worker opens one problem and its return sends one recovery', async () => {
        await waitFor('An empty queue', 60, async () => (await browser.expect('GET', `${workspace}/environments/${environment.environmentId}/queues`)).some((queue) => queue.waiting === 0));
        const known = new Set((await problems()).map((problem) => problem.id));
        await podman('stop', installation.name('application-worker'));
        const stoppedAt = Date.now();
        const opened = await waitFor('The problem of the queue', 300, problemOf('stuck_queue', (problem) => problem.severity === 'critical'));
        await waitFor('The alert', 90, async () => (await reasonsOf(opened.id)).length === 1);
        const alertSeconds = Math.round((Date.now() - stoppedAt) / 1000);
        const added = (await problems()).filter((problem) => !known.has(problem.id));
        assert(added.length === 1, `The stop opened ${added.map((problem) => problem.title).join(', ')}`);

        await podman('start', installation.name('application-worker'));
        const startedAt = Date.now();
        await waitFor('The recovery', 240, async () => (await reasonsOf(opened.id)).includes('resolved'));
        const recoverySeconds = Math.round((Date.now() - startedAt) / 1000);
        await pause(SETTLE_SECONDS * 1000);
        const reasons = await reasonsOf(opened.id);
        assert(reasons.length === 2, `The problem sent ${reasons.join(', ')}`);

        return `"${opened.title}" was sent after ${alertSeconds} s and its recovery after ${recoverySeconds} s, the webhooks are ${reasons.join(' and ')}`;
    });

    await step('An overdue scheduled task is found and resolves when the scheduler returns', async () => {
        await waitFor('The list of tasks', 90, async () => (await browser.expect('GET', `${workspace}/environments/${environment.environmentId}/tasks`)).length > 0);
        await podman('stop', installation.name('application-scheduler'));
        const missed = await waitFor('The problem of the task', 300, problemOf('scheduled_task'));
        const silent = await waitFor('The problem of the scheduler', 120, problemOf('silence'));
        await podman('start', installation.name('application-scheduler'));
        await waitFor('The end of both problems', 240, async () => (await problems()).every((problem) => ![missed.id, silent.id].includes(problem.id) || problem.state === 'resolved'));

        return `"${missed.title}" and "${silent.title}" opened and resolved`;
    });

    await step('The Zabbix endpoint answers', async () => {
        const response = await fetch(`${await installation.webUrl()}/export/zabbix`, { headers: { Authorization: `Bearer ${exportToken}` } });
        const summary = await response.json();
        assert(response.status === 200 && summary.environments.length === 1, `It answered ${response.status}`);
        const refused = await fetch(`${await installation.webUrl()}/export/zabbix`, { headers: { Authorization: 'Bearer wrong' } });
        assert(refused.status === 401, `A wrong token answered ${refused.status}`);

        return `${summary.services.length} services, ${summary.queues.length} queues, prepared ${Math.round(Date.now() / 1000) - summary.meta.generatedAt} s ago, a wrong token answers 401`;
    });

    await step(`An outage of ${OUTAGE_SECONDS} seconds loses no record`, async () => {
        const count = () => installation.query("select count(*) from events where name = 'outage.tick'").then(Number);
        await podman('stop', installation.name('web'));
        const stoppedAt = Date.now();
        await installation.visitRange(`/ticks/[1-${TICKS}]`, TICKS_PER_MINUTE);
        await pause(Math.max(0, OUTAGE_SECONDS * 1000 - (Date.now() - stoppedAt)));
        assert((await count()) === 0, 'Records arrived while the server was stopped');
        const outageSeconds = Math.round((Date.now() - stoppedAt) / 1000);
        await podman('start', installation.name('web'));
        await waitFor(`${TICKS} records`, 150, async () => (await count()) >= TICKS);
        await pause(15_000);
        const distinct = Number(await installation.query("select count(distinct payload::text) from events where name = 'outage.tick'"));
        assert((await count()) === TICKS && distinct === TICKS, `${await count()} records arrived, ${distinct} of them different`);

        return `${TICKS} of ${TICKS} records arrived once after ${outageSeconds} s without a server`;
    });

    const roles = ['web', 'worker', 'scheduler', 'database', 'agent'].map((role) => installation.name(role));
    say(`Memory: ${(await memoryOf(roles)).join(', ')}`);
}

if (!process.argv.includes('--no-build')) {
    say('The images are built');
    await build();
}

const installation = new Installation(IMAGES);

try {
    await prove(installation);
} catch (error) {
    say(error.message);
} finally {
    if (process.argv.includes('--keep')) {
        say(`The containers of ${installation.name('*')} stay`);
    } else {
        await installation.remove();
    }
}

process.exitCode = finish() ? 0 : 1;

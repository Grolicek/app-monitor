import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Browser } from './lib/browser.mjs';
import { podman } from './lib/containers.mjs';
import { onHost } from './lib/host.mjs';
import { assert, finish, pause, requiredStep, say, step, waitFor } from './lib/report.mjs';
import { UnitInstallation } from './lib/units.mjs';

const REPOSITORY = fileURLToPath(new URL('../../', import.meta.url));
const AGENT_IMAGE = process.env.AGENT_IMAGE ?? 'localhost/monitor-update-agent:latest';
const SERVER_IMAGE = process.env.SERVER_IMAGE ?? 'localhost/monitor-update-server:1.0.0';
const OWNER = { workspaceName: 'Proof', name: 'Owner', email: 'owner@example.com', password: 'correct-horse-battery-9' };
const BROKEN_MIGRATION = `<?php

return new class extends Illuminate\\Database\\Migrations\\Migration
{
    public function up(): void
    {
        Illuminate\\Support\\Facades\\Schema::create('half_done', fn ($table) => $table->id());
        Illuminate\\Support\\Facades\\DB::statement('select broken');
    }
};
`;
const STEPS = ['download', 'backup', 'prepare', 'switch', 'verify'];
const MIGRATION = `<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proof_marks', function (Blueprint $table): void {
            $table->id();
            $table->text('name');
        });
        Schema::table('events', fn (Blueprint $table) => $table->text('proof_note')->nullable());
    }
};
`;
const ENTRYPOINT = '/usr/local/lib/monitor/entrypoint.sh';
const VERSIONS = {
    2: `COPY migration.php /app/server/database/migrations/2099_01_01_000000_create_proof_marks_table.php`,
    3: `RUN sed -i 's/^    worker)$/    worker) exit 1/' ${ENTRYPOINT} && grep -q 'exit 1' ${ENTRYPOINT}`,
    4: `RUN sed -i '2i http_response_code(500); exit;' /app/server/public/index.php`,
};

function versionOf(number) {
    return `${number}.0.0`;
}

function imageOf(number) {
    return number === 1 ? SERVER_IMAGE : `localhost/monitor-update-server:${versionOf(number)}`;
}

async function buildFrom(base, version, tag, instruction) {
    const folder = await mkdtemp(join(tmpdir(), 'monitor-proof-'));

    try {
        await writeFile(join(folder, 'migration.php'), MIGRATION);
        await writeFile(join(folder, 'broken.php'), BROKEN_MIGRATION);
        await writeFile(join(folder, 'release.json'), JSON.stringify({ version, notes: `Notes of ${version}`, publishedAt: '2026-12-30T00:00:00Z' }));
        await writeFile(join(folder, 'Containerfile'), [
            `FROM ${base}`, 'USER root', instruction, 'COPY release.json /app/release.json', 'RUN chmod a+r /app/release.json /app/server/database/migrations/*',
            `ENV MONITOR_VERSION=${version}`, `LABEL org.opencontainers.image.version=${version}`, 'USER 10001:10001', '',
        ].join('\n'));
        await podman('build', '--quiet', '--tag', tag, folder);
    } finally {
        await rm(folder, { recursive: true });
    }
}

async function build() {
    await Promise.all([
        podman('build', '--quiet', '--build-arg', `VERSION=${versionOf(1)}`, '--tag', SERVER_IMAGE, REPOSITORY),
        podman('build', '--quiet', '--tag', AGENT_IMAGE, '--file', `${REPOSITORY}agent/packaging/Containerfile`, `${REPOSITORY}agent`),
    ]);
    await buildFrom(SERVER_IMAGE, versionOf(2), imageOf(2), VERSIONS[2]);
    await Promise.all([3, 4].map((number) => buildFrom(imageOf(2), versionOf(number), imageOf(number), VERSIONS[number])));
}

async function countRecords(installation) {
    const lines = await installation.query("select name || ' ' || count(*) || ' ' || count(distinct payload->>'number') || ' ' || coalesce(max((payload->>'number')::int), 0) from events where name like 'proof.%' group by name");

    return Object.fromEntries(lines.split('\n').filter(Boolean).map((line) => {
        const [name, stored, distinct, highest] = line.split(' ');

        return [name.replace('proof.', ''), { stored: Number(stored), distinct: Number(distinct), highest: Number(highest) }];
    }));
}

async function assertEverythingArrivedOnce(installation, summary) {
    const isComplete = (records) => ['agent', 'direct'].every((sender) => records[sender]?.distinct === summary.sent[sender]);
    await waitFor('The last batch of the agent', 60, async () => isComplete(await countRecords(installation))).catch(() => undefined);
    await pause(3000);
    const records = await countRecords(installation);
    const parts = Object.entries(records).map(([sender, { stored, distinct }]) => `${sender} sent ${summary.sent[sender]}, stored ${stored}, different ${distinct}`);
    const isExact = isComplete(records) && ['agent', 'direct'].every((sender) => records[sender].stored === summary.sent[sender]);
    assert(isExact, `${parts.join('. ')}. ${summary.failures.join(' | ')}`);

    return `${parts.join('. ')}. The longest answer took ${(summary.longestWaitMs / 1000).toFixed(1)} s, ${summary.slowCalls} answers took over a second, no sender repeated`;
}

async function prepareInstallation(installation) {
    await installation.startRegistry();
    await installation.publish(imageOf(1), versionOf(1));
    await installation.install(imageOf(1));
    const browser = new Browser(installation.url);
    await browser.expect('GET', '/api/v1/session');
    await browser.expect('POST', '/api/v1/setup', { ...OWNER, password_confirmation: OWNER.password });
    const session = await browser.expect('GET', '/api/v1/session');
    const workspace = `/api/v1/workspaces/${session.workspaces[0].slug}`;
    const project = await browser.expect('POST', `${workspace}/projects`, { name: 'Shop', platform: 'other', observeOnly: true });
    const environment = await browser.expect('POST', `${workspace}/projects/${project.slug}/environments`, { name: 'Production', isProduction: true });
    await installation.startSenders(AGENT_IMAGE, environment.token);

    return browser;
}

const updates = (browser) => browser.expect('GET', '/api/v1/system/updates');

function firstCheck(browser) {
    return waitFor('The first question of the updater', 90, async () => {
        const state = await updates(browser);

        return state.updater?.isConnected && !state.isChecking && state.checkedAt !== null && state;
    });
}

async function offer(installation, browser, number) {
    await installation.publish(imageOf(number), versionOf(number));
    await browser.expect('POST', '/api/v1/system/updates/check');
    await installation.systemctl(`start --no-block ${installation.name}-updater.service`);

    return waitFor(`The offer of version ${number}`, 100, async () => {
        const state = await updates(browser);

        return !state.isChecking && state.available?.version === versionOf(number) && state;
    });
}

async function install(installation, browser, number) {
    await browser.expect('POST', '/api/v1/system/updates/install', { version: versionOf(number) });
    await installation.systemctl(`start --no-block ${installation.name}-updater.service`);
}

async function endOf(browser, number, seconds) {
    return waitFor(`The end of the update to version ${number}`, seconds, async () => {
        const state = await updates(browser);

        return state.runs.find((run) => run.to === versionOf(number) && !['waiting', 'running'].includes(run.status));
    });
}

async function runningVersion(browser) {
    return (await updates(browser)).version;
}

async function proveUpdates(installation) {
    let browser;

    await requiredStep('Version 1 runs with systemd and receives 20 records in a second', async () => {
        browser = await prepareInstallation(installation);
        await installation.systemctl(`start ${installation.name}-updater.timer`);

        return `${installation.name} on port ${installation.port}`;
    });

    await requiredStep('The updater finds the monitor', async () => {
        const state = await firstCheck(browser);

        return `The updater ${state.updater.version} works with ${state.updater.engine} and found nothing newer than ${state.version}`;
    });

    await requiredStep('Version 2 with a new migration is offered, installed and serves', async () => {
        const state = await offer(installation, browser, 2);
        assert(state.available.notes.includes('Notes of 2.0.0'), 'The notes are missing');
        await install(installation, browser, 2);
        const run = await endOf(browser, 2, 240);
        assert(run.status === 'succeeded', `The run says ${run.status}. ${run.message}`);
        assert((await runningVersion(browser)) === versionOf(2), 'Another version serves');

        return `The run says ${run.status} with the backup ${run.backup.name} of ${run.backup.bytes} bytes`;
    });

    await step('Version 4, which answers with errors, never receives a request', async () => {
        const startedAt = (await installation.exec('web', 'cat /proc/1/stat')).stdout.split(' ')[21];
        await offer(installation, browser, 4);
        await install(installation, browser, 4);
        const run = await endOf(browser, 4, 120);
        assert(run.status === 'failed', `The run says ${run.status}`);
        assert((await installation.exec('web', 'cat /proc/1/stat')).stdout.split(' ')[21] === startedAt, 'The web role was restarted');

        return `The run says ${run.status} in the step ${run.step}. ${run.message}`;
    });

    await step('Version 3, whose worker breaks after the switch, is taken back', async () => {
        await offer(installation, browser, 3);
        await install(installation, browser, 3);
        const run = await endOf(browser, 3, 240);
        assert(run.status === 'returned', `The run says ${run.status}. ${run.message}`);
        assert((await runningVersion(browser)) === versionOf(2), 'Another version serves');

        return `The run says ${run.status}. ${run.message}`;
    });

    await step('Version 1 works on the database of version 2', async () => {
        await installation.systemctl(`stop ${installation.name}-updater.timer`);
        await waitFor('The end of the updater', 60, async () => (await onHost(`systemctl --user is-active ${installation.name}-updater.service`, { isAllowedToFail: true })).stdout !== 'active');
        await onHost(`podman tag ${imageOf(1)} localhost/${installation.name}-server:previous`);
        const { status, stdout } = await installation.updater('back');
        assert(status === 0, `The updater answered ${status}. ${stdout.slice(-300)}`);
        await pause(5000);
        assert((await runningVersion(browser)) === versionOf(1), 'Another version serves');
        assert((await installation.query("select count(*) from information_schema.columns where table_name = 'events' and column_name = 'proof_note'")) === '1', 'The new column is gone');

        return 'Version 1 serves and stores records beside the new column';
    });

    await step('Every record is there exactly once', async () => assertEverythingArrivedOnce(installation, await installation.stopSenders()));

    await step('The backup can be restored into an empty database', async () => {
        const { stdout } = await onHost(`set -e
file="$(ls ${installation.folder}/backups/*-1.0.0-*.dump | head -n 1)"
stat --format '%a' "$file"
podman exec ${installation.name}-database createdb --username monitor restored
podman exec -i ${installation.name}-database pg_restore --username monitor --dbname restored --no-owner --exit-on-error --single-transaction < "$file"`);
        const [events, users, marks] = (await installation.query("select (select count(*) from events), (select count(*) from users), to_regclass('proof_marks')", 'restored')).split('|');
        assert(stdout === '600' && Number(events) > 0 && users === '1' && marks === '', `It has mode ${stdout}, ${events} events, ${users} users`);

        return `It has mode ${stdout} and holds ${events} events of the time before version 2`;
    });
}

async function killDuring(installation, wantedStep) {
    const { folder, name } = installation;
    const delay = { download: 0.3, backup: 0.2, prepare: 4, switch: 0.5, verify: 3 }[wantedStep];

    return onHost(`
for try in $(seq 1 2400); do
    if grep -qx STEP=${wantedStep} ${folder}/state/run 2>/dev/null; then
        sleep ${delay}
        seen="$(grep STEP= ${folder}/state/run)"
        systemctl --user kill --signal KILL ${name}-updater.service
        echo "$seen"
        ${wantedStep === STEPS[0] ? '' : `sleep 1; systemctl --user start --no-block ${name}-updater.service`}
        exit 0
    fi
    sleep 0.05
done
exit 1`);
}

async function proveInterruptions(installation) {
    let browser;

    await requiredStep('Version 1 runs with systemd and receives 20 records in a second', async () => {
        browser = await prepareInstallation(installation);
        await installation.systemctl(`start ${installation.name}-updater.timer`);

        await firstCheck(browser);

        return `${installation.name} on port ${installation.port}`;
    });

    for (const [index, wantedStep] of STEPS.entries()) {
        const version = `1.0.${index + 1}`;

        await step(`A kill in the step ${wantedStep} is noticed and the update ends well`, async () => {
            const tag = `localhost/monitor-update-server:${version}`;
            await buildFrom(imageOf(1), version, tag, index === 0 ? VERSIONS[2] : `COPY migration.php /app/server/database/migrations/2099_01_01_000000_create_proof_marks_table.php`);
            await installation.publish(tag, version);
            await onHost(`podman exec -i ${installation.name}-web php artisan monitor:update:available <<< '{"version":"${version}"}'`);
            const killing = killDuring(installation, wantedStep);
            await browser.expect('POST', '/api/v1/system/updates/install', { version });
            await installation.systemctl(`start --no-block ${installation.name}-updater.service`);
            const { stdout } = await killing;
            const run = await waitFor('The end of the update', 240, async () => (await updates(browser)).runs.find((found) => found.to === version && !['waiting', 'running'].includes(found.status)));
            assert(run.status === 'succeeded', `The run says ${run.status}. ${run.message}`);
            assert((await runningVersion(browser)) === version, 'Another version serves');

            return `It was killed at ${stdout.replace('STEP=', '')} and version ${version} serves`;
        });
    }

    await step('Every record is there exactly once', async () => assertEverythingArrivedOnce(installation, await installation.stopSenders()));
}

async function proveFailures(installation) {
    let browser;
    const { name } = installation;
    const PROOF = 'localhost/monitor-update-server';

    async function attempt(version, instruction, { from = imageOf(1), prepare = '', meanwhile = '', seconds = 200 } = {}) {
        const startedAt = Date.now();

        if (instruction !== null) {
            await buildFrom(from, version, `${PROOF}:${version}`, instruction);
            await installation.publish(`${PROOF}:${version}`, version);
        }

        await onHost(`podman exec -i ${name}-web php artisan monitor:update:available <<< '{"version":"${version}"}'\n${prepare}`);
        await browser.expect('POST', '/api/v1/system/updates/install', { version });
        await installation.systemctl(`start --no-block ${name}-updater.service`);

        if (meanwhile !== '') {
            await onHost(meanwhile);
        }

        const run = await waitFor(`The end of the update to ${version}`, seconds, async () => (await updates(browser)).runs.find((found) => found.to === version && !['waiting', 'running'].includes(found.status)));

        return { ...run, seconds: Math.round((Date.now() - startedAt) / 1000), running: await runningVersion(browser) };
    }

    const useTool = (tool, script) => `mkdir -p ${installation.folder}/tools\ncat > ${installation.folder}/tools/${tool} <<'TOOL'\n#!/usr/bin/env bash\n${script}\nTOOL\nchmod 0755 ${installation.folder}/tools/${tool}`;
    const dropTool = (tool) => `rm ${installation.folder}/tools/${tool}`;

    async function expectNothingSwitched(version, instruction, options, reason) {
        const run = await attempt(version, instruction, options);
        assert(run.status === 'failed' && run.running === versionOf(1), `The run says ${run.status} and ${run.running} serves. ${run.message}`);
        assert(run.message.includes(reason), `The reason is "${run.message}"`);

        return `The run says failed after ${run.seconds} s and version 1 serves. ${run.message}`;
    }

    await requiredStep('Version 1 runs with systemd and receives 20 records in a second', async () => {
        browser = await prepareInstallation(installation);
        await installation.systemctl(`start ${name}-updater.timer`);
        await firstCheck(browser);

        return `${name} on port ${installation.port}`;
    });

    await step('A registry that is away changes nothing', () => expectNothingSwitched('1.1.1', null, {
        prepare: `podman stop --time 1 ${name}-registry`,
    }, 'cannot be pulled'));
    await onHost(`podman start ${name}-registry`);

    await step('A disk without room changes nothing', () => expectNothingSwitched('1.1.2', 'RUN true', {
        prepare: useTool('df', 'echo Avail; echo 1000000'),
    }, 'has 1 MB'));
    await onHost(dropTool('df'));

    await step('A dump that ends early changes nothing', () => expectNothingSwitched('1.1.3', 'RUN true', {
        prepare: useTool('podman', 'if [[ " $* " == *" pg_dump "* ]]; then /usr/bin/podman "$@" | head -c 90000; exit 0; fi\nexec /usr/bin/podman "$@"'),
    }, 'cannot be read back'));
    await onHost(dropTool('podman'));

    await step('A migration that fails halfway changes nothing', async () => {
        const seen = await expectNothingSwitched('1.1.4', 'COPY broken.php /app/server/database/migrations/2099_01_01_000001_create_half_done_table.php', {}, 'could not be prepared');
        assert((await installation.query("select coalesce(to_regclass('half_done')::text, 'nothing')")) === 'nothing', 'Half of the migration stayed');

        return seen;
    });

    await step('A web role that answers with errors after the switch is taken back', async () => {
        const run = await attempt('1.1.5', "RUN sed -i '2i if (getenv(\"LISTEN_FDS\")) { http_response_code(500); exit; }' /app/server/public/index.php");
        assert(run.status === 'returned' && run.running === versionOf(1), `The run says ${run.status} and ${run.running} serves. ${run.message}`);

        return `The run says returned after ${run.seconds} s. ${run.message}`;
    });

    await step('A host that stops in the middle of the switch finishes the update after its start', async () => {
        const run = await attempt('1.1.6', VERSIONS[2], {
            meanwhile: `
for try in $(seq 1 2400); do grep -qx STEP=switch ${installation.folder}/state/run 2>/dev/null && break; sleep 0.05; done
sleep 0.6
systemctl --user stop ${name}-updater.timer
systemctl --user kill --signal KILL ${name}-updater ${name}-web ${name}-worker ${name}-scheduler ${name}-database
podman kill --signal KILL ${name}-web ${name}-worker ${name}-scheduler ${name}-database
systemctl --user stop ${name}-web.socket ${name}-web ${name}-worker ${name}-scheduler ${name}-database
sleep 3
systemctl --user reset-failed "${name}-*"
systemctl --user start ${name}-web ${name}-worker ${name}-scheduler ${name}-updater.timer
exit 0`,
        });
        assert(run.status === 'succeeded' && run.running === '1.1.6', `The run says ${run.status} and ${run.running} serves. ${run.message}`);

        return `The run says succeeded after ${run.seconds} s and version 1.1.6 serves`;
    });

    await step('The agent loses nothing in all of this', async () => {
        const summary = await installation.stopSenders();
        await waitFor('The last batch of the agent', 90, async () => (await countRecords(installation)).agent?.distinct === summary.sent.agent).catch(() => undefined);
        const { agent, direct } = await countRecords(installation);
        assert(agent.stored === summary.sent.agent && agent.distinct === summary.sent.agent, `The agent took ${summary.sent.agent} and ${agent.stored} are stored, ${agent.distinct} different`);

        return `${agent.stored} of ${summary.sent.agent} records of the agent are there once. A sender that never repeats lost ${summary.sent.direct - direct.distinct} of ${summary.sent.direct}, while version 1.1.5 answered with errors and while the host was down`;
    });
}

const PROOFS = { '--interruptions': proveInterruptions, '--failures': proveFailures };

if (!process.argv.includes('--no-build')) {
    say('The images are built');
    await build();
}

const installation = new UnitInstallation();

try {
    const wanted = Object.keys(PROOFS).find((option) => process.argv.includes(option));
    await (PROOFS[wanted] ?? proveUpdates)(installation);
} catch (error) {
    say(error.message);
} finally {
    if (process.argv.includes('--log')) {
        console.log((await installation.updaterLog()).split('\n').filter((line) => line.includes(' monitor-updater[')).join('\n'));
    }

    if (process.argv.includes('--keep')) {
        say(`The installation ${installation.name} stays`);
    } else {
        await installation.remove();
    }
}

process.exitCode = finish() ? 0 : 1;

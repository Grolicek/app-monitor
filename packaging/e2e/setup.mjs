import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Browser } from './lib/browser.mjs';
import { podman, tryPodman } from './lib/containers.mjs';
import { assert, finish, requiredStep, say, step, waitFor } from './lib/report.mjs';
import { buildHost, SetupHost } from './lib/setup-host.mjs';

const REPOSITORY = fileURLToPath(new URL('../../', import.meta.url));
const SERVER_IMAGE = process.env.SERVER_IMAGE ?? 'localhost/monitor-setup-proof-server:1.0.0';
const AGENT_IMAGE = process.env.AGENT_IMAGE ?? 'localhost/monitor-setup-proof-agent:1.0.0';
const BROKEN_IMAGE = 'localhost/monitor-setup-proof-server:broken';
const VERSION = '1.0.0';
const OWNER = { workspaceName: 'Proof', name: 'Owner', email: 'owner@example.com', password: 'correct-horse-battery-9' };
const LINK = /http:\/\/[^\s/]+\/setup#code=([A-Za-z0-9_-]{43})/;
const UNCHANGED = 'Nothing was changed';
const ROLES = ['web', 'worker', 'scheduler', 'database'];
const STARTS = {
    quadlet: `podman inspect --format '{{.Name}} {{.State.StartedAt}}' ${ROLES.map((role) => `monitor-${role}`).join(' ')}`,
    compose: "podman ps --filter label=com.docker.compose.project=monitor --format '{{.Names}} {{.StartedAt}}' | sort",
};
const FINGERPRINT = {
    quadlet: "podman secret inspect --showsecret --format '{{.SecretData}}' monitor-app-key monitor-database-password | sha256sum",
    compose: "grep -E '^(APP_KEY|DB_PASSWORD)=' ~/.config/monitor/.env ~/monitor/.env 2>/dev/null | cut -d : -f 2- | sha256sum",
};
const DATABASE = {
    quadlet: 'podman exec -i monitor-database',
    compose: 'podman exec -i monitor-database-1',
};
const HANDMADE = {
    quadlet: `
cd ~/monitor
podman pull --quiet 127.0.0.1:5000/proof/monitor-server:1.0.0
podman tag 127.0.0.1:5000/proof/monitor-server:1.0.0 localhost/monitor-server:current
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" | podman secret create monitor-app-key -
head -c 24 /dev/urandom | base64 | tr -d '/+=\\n' | podman secret create monitor-database-password -
mkdir -p ~/.config/containers/systemd/monitor ~/.config/systemd/user ~/.config/monitor
cp packaging/quadlet/*.container packaging/quadlet/*.network packaging/quadlet/*.volume ~/.config/containers/systemd/monitor/
sed 's/127.0.0.1:8080/8090/' packaging/quadlet/monitor-web.socket > ~/.config/systemd/user/monitor-web.socket
sed 's|^APP_URL=.*|APP_URL=http://monitor-host:8090|' packaging/server.env.example > ~/.config/monitor/server.env
echo MONITOR_EVENT_DAYS=21 >> ~/.config/monitor/server.env
systemctl --user daemon-reload
systemctl --user enable --now monitor-web.socket
systemctl --user start monitor-web monitor-worker monitor-scheduler`,
    compose: `
cd ~/monitor
podman pull --quiet 127.0.0.1:5000/proof/monitor-server:1.0.0
podman tag 127.0.0.1:5000/proof/monitor-server:1.0.0 localhost/monitor-server:current
podman pull --quiet docker.io/library/postgres:18-alpine
sed 's|^APP_URL=.*|APP_URL=http://monitor-host:8090|; s|^MONITOR_HTTP=.*|MONITOR_HTTP=8090|' packaging/server.env.example > .env
echo MONITOR_EVENT_DAYS=21 >> .env
printf 'APP_KEY=base64:%s\\nDB_PASSWORD=%s\\n' "$(head -c 32 /dev/urandom | base64)" "$(head -c 24 /dev/urandom | base64 | tr -d '/+=')" >> .env
chmod 600 .env
docker compose up --detach --wait --no-build`,
};

async function buildFrom(base, tag, instructions) {
    const folder = await mkdtemp(join(tmpdir(), 'monitor-setup-'));

    try {
        await writeFile(join(folder, 'stub.php'), `
Illuminate\\Support\\Facades\\Artisan::command('monitor:setup-link', function (): int {
    if (App\\Models\\User::query()->exists()) {
        return 1;
    }

    $this->line(config('app.url').'/setup#code='.getenv('MONITOR_SETUP_CODE'));

    return 0;
});
`);
        await writeFile(join(folder, 'Containerfile'), [`FROM ${base}`, 'USER root', ...instructions, 'USER 10001:10001', ''].join('\n'));
        await podman('build', '--quiet', '--tag', tag, folder);
    } finally {
        await rm(folder, { recursive: true });
    }
}

async function build() {
    await Promise.all([
        buildHost(),
        process.env.SERVER_IMAGE === undefined && podman('build', '--quiet', '--build-arg', `VERSION=${VERSION}`, '--tag', SERVER_IMAGE, REPOSITORY),
        process.env.AGENT_IMAGE === undefined && podman('build', '--quiet', '--tag', AGENT_IMAGE, '--file', `${REPOSITORY}agent/packaging/Containerfile`, `${REPOSITORY}agent`),
    ]);
}

async function prepareImages() {
    const { stdout } = await podman('run', '--rm', '--entrypoint', 'php', SERVER_IMAGE, 'artisan', 'list', '--raw');
    let image = SERVER_IMAGE;

    if (!stdout.includes('monitor:setup-link')) {
        image = 'localhost/monitor-setup-proof-server:stub';
        await buildFrom(SERVER_IMAGE, image, ['COPY stub.php /tmp/stub.php', 'RUN cat /tmp/stub.php >> /app/server/routes/console.php']);
        say('The server image has no monitor:setup-link, so a stub prints the link');
    }

    await buildFrom(image, BROKEN_IMAGE, ["RUN sed -i '2i echo it failed on purpose >&2; exit 1' /usr/local/lib/monitor/entrypoint.sh"]);

    return image;
}

class Proof {
    constructor(engine, purpose, image) {
        this.engine = engine;
        this.host = new SetupHost(purpose, engine === 'compose' ? { DOCKER_HOST: 'unix:///run/user/2000/podman/podman.sock' } : {});
        this.image = image;
        this.label = purpose;
    }

    step(name, proof) {
        return step(`${this.label}: ${name}`, proof);
    }

    requiredStep(name, proof) {
        return requiredStep(`${this.label}: ${name}`, proof);
    }

    async prepare(image = this.image) {
        await this.host.start();

        if (this.engine === 'compose') {
            await this.host.do('systemctl --user enable --now podman.socket');
        }

        await this.host.publish(image, AGENT_IMAGE, VERSION);
    }

    get options() {
        return `--engine ${this.engine}`;
    }

    starts() {
        return this.host.do(STARTS[this.engine]);
    }

    fingerprint() {
        return this.host.do(FINGERPRINT[this.engine]);
    }

    async users() {
        return this.host.do(`${DATABASE[this.engine]} psql --username monitor --dbname monitor --tuples-only --no-align --command 'select count(*) from users' 2>/dev/null < /dev/null`);
    }

    async answers(port) {
        return (await this.host.try(`curl --silent --output /dev/null --max-time 10 --write-out '%{http_code}' http://127.0.0.1:${port}/up`)).output;
    }

    async expectDone(answer, ...texts) {
        assert(answer.status === 0, `It answered ${answer.status}. ${answer.output.slice(-900)}`);

        for (const text of texts) {
            assert(answer.output.includes(text), `"${text}" is missing in ${answer.output.slice(-900)}`);
        }
    }

    async expectNoStart(action) {
        const before = await this.starts();
        const seen = await action();
        assert(before === (await this.starts()), 'A container was started again');

        return seen;
    }

    async signUp(code) {
        const browser = new Browser(await this.host.webUrl());
        await browser.expect('GET', '/api/v1/session');
        await browser.createOwner(OWNER, code);
        const session = await browser.expect('GET', '/api/v1/session');
        const workspace = `/api/v1/workspaces/${session.workspaces[0].slug}`;
        const project = await browser.expect('POST', `${workspace}/projects`, { name: 'Shop', platform: 'other', observeOnly: true });

        return (await browser.expect('POST', `${workspace}/projects/${project.slug}/environments`, { name: 'Production', isProduction: true })).token;
    }

    async codeOfLink() {
        const { output } = await this.host.setup('link');

        return LINK.exec(output)?.[1];
    }

    async kill(signal, options) {
        return this.host.try(`
monitor-setup ${options} > ~/killed.log 2>&1 < /dev/null &
run=$!
for try in $(seq 1 600); do [[ -e ~/.local/state/monitor-setup/open ]] && break; sleep 0.05; done
sleep 1
kill -${signal} $run
wait $run
status=$?
cat ~/killed.log
exit $status`);
    }
}

async function proveFresh(proof) {
    const { host } = proof;
    let token = '';

    await proof.requiredStep('A host without the monitor is ready', async () => {
        await proof.prepare(BROKEN_IMAGE);

        return host.name;
    });

    await proof.step('Damaged files are refused before anything runs', async () => {
        await host.do('cp ~/files/monitor-host.tar.gz ~/kept.tar.gz; echo x >> ~/files/monitor-host.tar.gz');
        const answer = await host.install(proof.options);
        await host.do('mv ~/kept.tar.gz ~/files/monitor-host.tar.gz');
        assert(answer.status !== 0 && answer.output.includes(UNCHANGED), answer.output);
        assert((await host.do('ls ~/.local/bin 2>/dev/null | wc -l')) === '0', 'Something was installed');

        return answer.output;
    });

    await proof.step('A dry run and a run without a terminal change nothing', async () => {
        await proof.expectDone(await host.install(`${proof.options} --yes --dry-run`), 'This was a dry run');
        const { status, output } = await host.install(proof.options, 'setsid');
        assert(status !== 0 && output.includes('Add --yes'), output);
        assert((await host.do('podman ps -aq | wc -l; ls ~/.config/monitor ~/.local/bin 2>/dev/null | wc -l')) === '0\n0', 'Something was created');

        return 'No container, no program, no settings';
    });

    await proof.step('A version that does not start leaves nothing running', async () => {
        const { status, output } = await host.install(`${proof.options} --yes`);
        assert(status !== 0 && output.includes('Nothing runs') && output.includes('failed on purpose'), output.slice(-900));
        assert((await host.do('podman ps -q | wc -l')) === '0', 'A container runs');

        return output.split('\n').slice(-2).join(' ');
    });

    await proof.requiredStep('The same command installs the monitor afterwards', async () => {
        await host.publish(proof.image, AGENT_IMAGE, VERSION);
        await host.do('(setsid bash -c "while [[ ! -e ~/watched ]]; do ps -eo args; sleep 0.05; done > ~/processes" > /dev/null 2>&1 &)');
        const answer = await host.install(`${proof.options} --yes`);
        await host.do('touch ~/watched');
        await proof.expectDone(answer);
        assert(LINK.test(answer.output), `No link in ${answer.output.slice(-900)}`);
        assert((await proof.answers(8080)) === '200', 'It does not answer');
        const settings = proof.engine === 'quadlet' ? 'server.env' : '.env';
        assert((await host.do(`stat --format %a ~/.config/monitor/${settings}`)) === '600', 'The settings are open to others');
        const secrets = proof.engine === 'quadlet' ? "podman secret inspect --showsecret --format '{{.SecretData}}' monitor-app-key monitor-database-password" : `sed -n 's/^\\(APP_KEY\\|DB_PASSWORD\\)=//p' ~/.config/monitor/${settings}`;
        await host.do(`{ ${secrets}; sed -n 's/^MONITOR_SETUP_CODE=//p' ~/.config/monitor/${settings}; } | sed 's/^base64://' > ~/secrets`);
        assert((await host.do('wc -l < ~/secrets; wc -l < ~/processes | grep -c ...; grep -cFf ~/secrets ~/processes || true; rm ~/secrets ~/processes')) === '3\n1\n0', 'A secret was in the list of processes');
        const hints = await host.do(`grep -E '^(MONITOR_HINT|APP_URL|MONITOR_TRUSTED)' ~/.config/monitor/${settings}`);

        for (const hint of ['TIMEZONE=Europe/Bratislava', 'LOCALE=sk', 'HOSTNAME=monitor-host', `ENGINE=${proof.engine}`, 'REPOSITORY=proof/monitor']) {
            assert(hints.includes(`MONITOR_HINT_${hint}`), `${hint} is missing in ${hints}`);
        }

        return `${LINK.exec(answer.output)[0].split('#')[0]} with a code of 32 bytes. ${hints.replaceAll('\n', ' ')}`;
    });

    await proof.step('A second run changes nothing', () => proof.expectNoStart(async () => {
        const before = await proof.fingerprint();
        const answer = await host.install(`${proof.options} --yes`);
        await proof.expectDone(answer, UNCHANGED);
        assert(before === (await proof.fingerprint()), 'A key changed');

        return 'No container was started again and both keys are the same';
    }));

    await proof.step('A port in use is refused', () => proof.expectNoStart(async () => {
        const { status, output } = await host.setup('change --port 8900');
        assert(status !== 0 && output.includes('Another program uses port 8900'), output);

        return output.split('\n').at(-1);
    }));

    await proof.requiredStep('The port and the reach change together', async () => {
        const before = await proof.fingerprint();
        await proof.expectDone(await host.setup('change --reach network --port 8090 --address monitor-host'), 'http://monitor-host:8090');
        assert((await proof.answers(8090)) === '200' && (await proof.answers(8080)) === '000', 'The ports are wrong');
        assert(before === (await proof.fingerprint()), 'A key changed');
        token = await proof.signUp(await proof.codeOfLink());
        const { status, output } = await host.setup('link');
        assert(status === 1 && output.includes('exists already'), output);

        return 'Port 8090 answers, 8080 is closed, the first account exists and the link is void';
    });

    await proof.step('The updater goes off and on again while the monitor runs on', () => proof.expectNoStart(async () => {
        const timer = 'systemctl --user is-active monitor-updater.timer || true';
        assert((await host.do(timer)) === 'active', 'The timer does not run');
        await proof.expectDone(await host.setup('change --updater off'));
        assert((await host.do(timer)) === 'inactive', 'The timer runs');
        await proof.expectDone(await host.setup('change --updater on'));
        assert((await host.do(timer)) === 'active', 'The timer does not run');
        await host.do('systemctl --user start --wait monitor-updater.service');

        return `The timer runs. ${(await host.do('monitor-updater status')).split('\n')[0]}`;
    }));

    await proof.step('The agent takes its token and works', () => proof.expectNoStart(async () => {
        const refused = await host.try('monitor-setup change --agent on < /dev/null');
        assert(refused.status !== 0 && refused.output.includes('needs the token'), refused.output);
        const { status, output } = await host.try(`printf '%s\\n' '${token}' > ~/token; chmod 600 ~/token; monitor-setup change --agent-token-file ~/token`);
        assert(status === 0, output.slice(-900));
        assert(!output.includes(token), 'The token was printed');
        await proof.expectDone(await host.setup('status'), 'running');
        await proof.expectDone(await host.setup('change --agent off'));
        assert((await host.do("podman ps --format '{{.Names}}' | grep -c agent || true")) === '0', 'The agent runs');

        return 'It signs in, and it is gone after --agent off';
    }));

    await proof.step('An interrupted change goes back, a killed one is finished by the next run', async () => {
        const interrupted = await proof.kill('TERM', 'change --port 8091');
        assert(interrupted.status !== 0 && interrupted.output.includes('former settings'), interrupted.output.slice(-600));
        assert((await proof.answers(8090)) === '200', 'The former port does not answer');
        await proof.kill('KILL', 'change --port 8092');
        const answer = await host.setup('install --yes');
        await proof.expectDone(answer, 'stopped in the middle');
        assert((await proof.answers(8092)) === '200' && (await proof.users()) === '1', 'The change was not finished');
        await proof.expectDone(await host.setup('change --port 8090'));

        return 'TERM left port 8090, KILL ended with port 8092';
    });

    await proof.step('Removed with its data kept, and installed again on it', async () => {
        const before = await proof.fingerprint();
        await proof.expectDone(await host.setup('remove --yes'), 'its data is kept');
        assert((await host.do("podman ps -aq | wc -l; systemctl --user list-units --all --plain --no-legend 'monitor*' | grep -c ' active ' || true")) === '0\n0', 'Something is left');
        await proof.expectDone(await host.setup('install --yes'), 'data of an earlier installation');
        assert((await proof.users()) === '1' && before === (await proof.fingerprint()), 'The data or a key is gone');
        assert((await proof.answers(8090)) === '200', 'It does not answer');

        return 'The account, both keys and the port are the same';
    });

    await proof.step('A missing key stops a new installation', async () => {
        await proof.expectDone(await host.setup('remove --yes'));
        const [hide, bring] = proof.engine === 'quadlet'
            ? ["podman secret inspect --showsecret --format '{{.SecretData}}' monitor-app-key > ~/key; podman secret rm monitor-app-key", "tr -d '\\n' < ~/key | podman secret create monitor-app-key -"]
            : ["cp ~/.config/monitor/.env ~/key; sed -i '/^APP_KEY=/d' ~/.config/monitor/.env", 'cp ~/key ~/.config/monitor/.env'];
        await host.do(hide);
        const { status, output } = await host.setup('install --yes');
        await host.do(bring);
        assert(status !== 0 && output.includes('would not fit the data'), output);
        await proof.expectDone(await host.setup('install --yes'));

        return 'It says how to bring the key back, and works with it';
    });

    await proof.step('Removed with its data, nothing is left', async () => {
        await proof.expectDone(await host.setup('remove --data --yes'));
        const left = await host.do("podman volume ls -q | grep monitor || true; podman secret ls -q; podman ps -aq; ls -d ~/.config/monitor ~/.local/share/monitor ~/.local/bin/monitor-* 2>/dev/null || true");
        assert(left === '', `Left are ${left}`);

        return 'No volume, secret, container, program or setting';
    });
}

async function proveTakeover(proof) {
    const { host } = proof;
    let before = '';

    await proof.requiredStep('An installation of 0.1.0 made by hand holds an account', async () => {
        await proof.prepare();
        await host.bringSourceOf('v0.1.0');
        await host.do(HANDMADE[proof.engine]);
        await waitFor('The start of the monitor', 90, async () => (await proof.answers(8090)) === '200');
        await proof.signUp(await host.do(`podman exec ${proof.engine === 'quadlet' ? 'monitor-web' : 'monitor-web-1'} php artisan monitor:setup-link 2>/dev/null < /dev/null | sed 's/.*code=//'`));
        before = await proof.fingerprint();

        return host.name;
    });

    await proof.step('It is shown first and left alone after a no', () => proof.expectNoStart(async () => {
        const { status, output } = await host.inTerminal(',,,n', `bash -c "curl -fsSL http://127.0.0.1:8900/install.sh | bash"`);
        assert(status !== 0 && output.includes('made by hand') && output.includes(UNCHANGED), output.slice(-1200));

        return 'It names the folder, the address, the version, the volume and each file';
    }));

    await proof.step('It is taken over in a terminal with Enter to each question', async () => {
        const { status, output } = await host.inTerminal(',,,', `bash -c "curl -fsSL http://127.0.0.1:8900/install.sh | bash"`);
        assert(status === 0, output.slice(-1500));
        assert((await proof.users()) === '1' && before === (await proof.fingerprint()), 'The data or a key is gone');
        assert((await proof.answers(8090)) === '200', 'It does not answer');
        const settings = proof.engine === 'quadlet' ? '~/.config/monitor/server.env' : '~/monitor/.env';
        assert((await host.do(`grep -c '^MONITOR_EVENT_DAYS=21$\\|^APP_URL=http://monitor-host:8090$' ${settings}`)) === '2', 'A setting is gone');

        return 'The account, both keys, the address and an own setting are there';
    });

    await proof.step('A second run changes nothing, and a change works', async () => {
        await proof.expectNoStart(async () => proof.expectDone(await host.setup('install --yes'), UNCHANGED));
        await proof.expectDone(await host.setup('change --updater on'));
        await proof.expectDone(await host.setup('status'), 'yes');
        await proof.expectDone(await host.setup('remove --yes'));
        await proof.expectDone(await host.setup('install --yes'));
        assert((await proof.users()) === '1', 'The data is gone');

        return 'The updater is on, and the data survived a removal';
    });

    await proof.step('A domain brings its certificate, and a proxy takes its place', async () => {
        await proof.expectDone(await host.setup('change --reach domain --address monitor.localhost --port 8080 --https-port 8443'), 'https://monitor.localhost:8443');
        const secure = await host.do("curl --silent --insecure --output /dev/null --write-out '%{http_code}' https://monitor.localhost:8443/up; curl --silent --output /dev/null --write-out ' %{http_code}' http://monitor.localhost:8080/up");
        assert(secure === '200 308', `It answers ${secure}`);
        await proof.expectDone(await host.setup('change --reach proxy --address https://monitor.example.com'), 'https://monitor.example.com');
        const listens = await host.do("ss -Hltn 'sport = :8080 or sport = :8443' | awk '{print $4}' | sort -u");
        assert((await proof.answers(8080)) === '200' && !/^(\*|0\.0\.0\.0|\[::\]):/m.test(listens), `It listens at ${listens}`);

        return 'HTTPS answers, HTTP leads there, and behind the proxy only the loopback address is open';
    });
}

const PROOFS = {
    'quadlet-fresh': (image) => [new Proof('quadlet', 'quadlet-fresh', image), proveFresh],
    'quadlet-takeover': (image) => [new Proof('quadlet', 'quadlet-takeover', image), proveTakeover],
    'compose-fresh': (image) => [new Proof('compose', 'compose-fresh', image), proveFresh],
    'compose-takeover': (image) => [new Proof('compose', 'compose-takeover', image), proveTakeover],
};

if (!process.argv.includes('--no-build')) {
    say('The images are built');
    await build();
}

const image = await prepareImages();
const wanted = Object.keys(PROOFS).filter((name) => process.argv.includes(name));

await Promise.all((wanted.length === 0 ? Object.keys(PROOFS) : wanted).map(async (name) => {
    const [proof, prove] = PROOFS[name](image);

    try {
        await prove(proof);
    } catch (error) {
        say(`${name}: ${error.message}`);
    } finally {
        if (process.argv.includes('--keep')) {
            say(`The host ${proof.host.name} stays`);
        } else {
            await proof.host.remove();
        }
    }
}));

if (!process.argv.includes('--keep')) {
    await tryPodman('image', 'rm', BROKEN_IMAGE);
}

process.exitCode = finish() ? 0 : 1;

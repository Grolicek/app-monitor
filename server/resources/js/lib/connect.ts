export interface ConnectInput {
    platform: string | undefined;
    origin: string;
    token: string;
    /** The repository of the images as owner/name, when the installer told it. */
    repository: string | null;
}

export interface ConnectSnippet {
    /** The key of the text. */
    key: 'variables' | 'laravel' | 'agent' | 'node' | 'nodeCode' | 'proof';
    value: string;
}

const SOURCE_FOLDER = 'monitor-source';

function clone(repository: string): string {
    return `git clone --depth 1 https://github.com/${repository}.git ${SOURCE_FOLDER}`;
}

function laravelCommands(repository: string): string {
    const source = JSON.stringify({
        type: 'path',
        url: `${SOURCE_FOLDER}/extensions/laravel`,
        options: { symlink: false },
    });

    return [
        clone(repository),
        `composer config repositories.monitor '${source}'`,
        'composer require "monitor/laravel:*@dev"',
        'php artisan monitor:install',
    ].join('\n');
}

function nodeCommands(repository: string): string {
    return [
        clone(repository),
        `(cd ${SOURCE_FOLDER}/extensions/node && npm ci && npm pack)`,
        `npm install ./${SOURCE_FOLDER}/extensions/node/monitor-node-*.tgz`,
    ].join('\n');
}

const NODE_CODE = `import { init } from '@monitor/node'

init({
    url: process.env.MONITOR_URL,
    token: process.env.MONITOR_TOKEN,
    service: 'app',
})`;

function agentCommand({ origin, token, repository }: ConnectInput): string {
    return [
        'docker run --detach --name monitor-agent --restart unless-stopped --network host --read-only \\',
        `  --env MONITOR_SERVER=${origin} --env MONITOR_TOKEN=${token} \\`,
        `  ghcr.io/${String(repository).toLowerCase()}-agent:stable`,
    ].join('\n');
}

function proofCommand({ origin, token }: ConnectInput): string {
    return [
        `curl --request POST ${origin}/api/v1/ingest/events \\`,
        `  --header "Authorization: Bearer ${token}" --header "Content-Type: application/json" \\`,
        `  --data '{"events":[{"type":"custom","name":"first.record"}]}'`,
    ].join('\n');
}

/** Everything a person copies to connect an application, in the order of work. */
export function connectSnippets(input: ConnectInput): ConnectSnippet[] {
    const { platform, origin, token, repository } = input;
    const usesExtension = platform === 'laravel' || platform === 'node';
    const address = usesExtension ? 'MONITOR_URL' : 'MONITOR_SERVER';
    const snippets: ConnectSnippet[] = [{ key: 'variables', value: `${address}=${origin}\nMONITOR_TOKEN=${token}` }];

    if (platform === 'node') {
        if (repository !== null) {
            snippets.push({ key: 'node', value: nodeCommands(repository) });
        }

        snippets.push({ key: 'nodeCode', value: NODE_CODE });
    } else if (repository !== null) {
        snippets.push({ key: 'agent', value: agentCommand(input) });
    }

    if (platform === 'laravel' && repository !== null) {
        snippets.push({ key: 'laravel', value: laravelCommands(repository) });
    }

    return [...snippets, { key: 'proof', value: proofCommand(input) }];
}

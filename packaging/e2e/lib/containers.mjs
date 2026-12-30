import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const run = promisify(execFile);
const LARGEST_OUTPUT_BYTES = 64 * 1024 * 1024;

export async function podman(...parameters) {
    const { stdout, stderr } = await run('podman', parameters, { maxBuffer: LARGEST_OUTPUT_BYTES });

    return { stdout: stdout.trim(), stderr: stderr.trim() };
}

export async function tryPodman(...parameters) {
    try {
        return await podman(...parameters);
    } catch (error) {
        return { stdout: String(error.stdout ?? ''), stderr: String(error.stderr ?? error.message) };
    }
}

export async function publishedPort(container, port) {
    const { stdout } = await podman('port', container, String(port));

    return Number(stdout.split('\n')[0].split(':').at(-1));
}

export async function memoryOf(containers) {
    const { stdout } = await podman('stats', '--no-stream', '--format', '{{.Name}} {{.MemUsage}}', ...containers);

    return stdout.split('\n').map((line) => line.split(' / ')[0]);
}

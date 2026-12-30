import { spawn } from 'node:child_process';
import { tmpdir } from 'node:os';

const SHELL = process.platform === 'win32' ? ['podman', ['machine', 'ssh', 'bash', '-s']] : ['bash', ['-s']];

export function onHost(script, { isAllowedToFail = false } = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(...SHELL, { cwd: tmpdir(), stdio: ['pipe', 'pipe', 'pipe'] });
        const output = { stdout: '', stderr: '' };
        child.stdout.on('data', (chunk) => {
            output.stdout += chunk;
        });
        child.stderr.on('data', (chunk) => {
            output.stderr += chunk;
        });
        child.on('error', reject);
        child.on('close', (status) => {
            if (status !== 0 && !isAllowedToFail) {
                reject(new Error(`The host answered ${status}: ${output.stderr.trim().slice(-600)}`));

                return;
            }

            resolve({ status, stdout: output.stdout.trim(), stderr: output.stderr.trim() });
        });
        child.stdin.end(script);
    });
}

export function writeFiles(folder, files) {
    const parts = Object.entries(files).map(([name, content]) => {
        const text = Buffer.from(content).toString('base64');

        return `mkdir -p "$(dirname "${folder}/${name}")"\nbase64 --decode > "${folder}/${name}" <<'CONTENT'\n${text}\nCONTENT`;
    });

    return onHost(`set -e\numask 077\n${parts.join('\n')}\n`);
}

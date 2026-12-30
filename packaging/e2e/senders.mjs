import { appendFileSync } from 'node:fs';
import { connect } from 'node:net';

const { SERVER, AGENT_PORT, TOKEN, TOKEN_HASH } = process.env;
const EVERY_MS = 100;
const LONGEST_WAIT_MS = 60_000;
const sent = { agent: 0, direct: 0 };
const failed = { agent: 0, direct: 0 };
const waits = [];
const openCalls = new Set();
let isStopping = false;

function eventOf(sender, number) {
    return { type: 'log', name: `proof.${sender}`, occurredAt: new Date().toISOString(), attributes: { number } };
}

function track(sender, call) {
    sent[sender]++;
    const tracked = call.catch((error) => {
        failed[sender]++;
        appendFileSync('/out/failures', `${new Date().toISOString()} ${sender} ${sent[sender]} ${error.message} ${error.cause?.message ?? ''}\n`);
    }).finally(() => openCalls.delete(tracked));
    openCalls.add(tracked);
}

async function sendDirectly(number) {
    const startedAt = Date.now();
    const response = await fetch(`${SERVER}/api/v1/ingest/events`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${TOKEN}`, 'Content-Type': 'application/json', Connection: 'close' },
        body: JSON.stringify({ events: [eventOf('direct', number)] }),
        signal: AbortSignal.timeout(LONGEST_WAIT_MS),
    });
    waits.push(Date.now() - startedAt);

    if (!response.ok) {
        throw new Error(`Status ${response.status}`);
    }
}

function sendToAgent(number) {
    const body = `v1:${TOKEN_HASH}:${JSON.stringify([{ t: 'monitor-event', ...eventOf('agent', number) }])}`;

    return new Promise((resolve, reject) => {
        const socket = connect(Number(AGENT_PORT), '127.0.0.1');
        let answer = '';
        socket.on('data', (chunk) => {
            answer += chunk;
        });
        socket.on('error', reject);
        socket.on('close', () => (answer === '2:OK' ? resolve() : reject(new Error(`The agent answered "${answer}"`))));
        socket.write(`${Buffer.byteLength(body)}:${body}`);
    });
}

const timer = setInterval(() => {
    track('direct', sendDirectly(sent.direct + 1));
    track('agent', sendToAgent(sent.agent + 1));
}, EVERY_MS);

async function stop() {
    if (isStopping) {
        return;
    }

    isStopping = true;
    clearInterval(timer);
    await Promise.all(openCalls);
    console.log(JSON.stringify({ sent, failed, longestWaitMs: Math.max(0, ...waits), slowCalls: waits.filter((wait) => wait > 1000).length }));
    process.exit(0);
}

process.on('SIGTERM', stop);

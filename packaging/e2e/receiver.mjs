import { createHmac, timingSafeEqual } from 'node:crypto';
import { createServer } from 'node:http';

const secret = process.env.WEBHOOK_SECRET ?? '';
const deliveries = [];

function isSigned(headers, body) {
    const expected = createHmac('sha256', secret).update(`${headers['x-monitor-timestamp']}.${body}`).digest('hex');
    const received = String(headers['x-monitor-signature'] ?? '');

    return received.length === expected.length && timingSafeEqual(Buffer.from(received), Buffer.from(expected));
}

async function readBody(request) {
    const chunks = [];

    for await (const chunk of request) {
        chunks.push(chunk);
    }

    return Buffer.concat(chunks).toString();
}

createServer(async (request, response) => {
    if (request.method === 'GET') {
        response.setHeader('Content-Type', 'application/json').end(JSON.stringify(deliveries));

        return;
    }

    const body = await readBody(request);
    deliveries.push({ receivedAt: new Date().toISOString(), isSigned: isSigned(request.headers, body), body: JSON.parse(body) });
    response.writeHead(204).end();
}).listen(9000);

process.once('SIGTERM', () => process.exit(0));

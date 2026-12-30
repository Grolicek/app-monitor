import http from 'node:http';

const HUB = '/.well-known/mercure?match=*';

export class LiveStream {
    signals = [];
    #request;

    async open(baseUrl, cookie) {
        const headers = { Accept: 'text/event-stream', ...(cookie === undefined ? {} : { Cookie: `monitor_live=${cookie}` }) };

        return new Promise((resolve, reject) => {
            this.#request = http.get(baseUrl + HUB, { agent: false, headers }, (response) => {
                response.on('data', (chunk) => this.#read(String(chunk)));
                response.on('error', () => undefined);
                resolve(response.statusCode);
            });
            this.#request.on('error', reject);
        });
    }

    close() {
        this.#request.destroy();
    }

    #read(text) {
        for (const [, data] of text.matchAll(/^data: (.*)$/gm)) {
            this.signals.push({ ...JSON.parse(data), receivedAt: performance.now() });
        }
    }
}

export class Browser {
    #cookies = new Map();
    #baseUrl;

    constructor(baseUrl) {
        this.#baseUrl = baseUrl;
    }

    async request(method, path, body) {
        const response = await fetch(this.#baseUrl + path, {
            method,
            redirect: 'manual',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                Cookie: [...this.#cookies].map(([name, value]) => `${name}=${value}`).join('; '),
                'X-XSRF-TOKEN': decodeURIComponent(this.#cookies.get('XSRF-TOKEN') ?? ''),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });

        this.#remember(response.headers.getSetCookie());
        const text = await response.text();

        return { status: response.status, body: text === '' ? null : JSON.parse(text) };
    }

    async expect(method, path, body) {
        const answer = await this.request(method, path, body);

        if (answer.status >= 400) {
            throw new Error(`${method} ${path} answered ${answer.status}: ${JSON.stringify(answer.body)}`);
        }

        return answer.body?.data ?? answer.body;
    }

    cookie(name) {
        return this.#cookies.get(name);
    }

    #remember(cookies) {
        for (const cookie of cookies) {
            const [pair] = cookie.split(';');
            const separator = pair.indexOf('=');
            this.#cookies.set(pair.slice(0, separator), pair.slice(separator + 1));
        }
    }
}

import { promisify } from 'node:util'
import { gzip } from 'node:zlib'

const compress = promisify(gzip)
const REQUEST_TIMEOUT_MS = 5000
const LOCAL_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]'])

export type Outcome = { kind: 'accepted' } | { kind: 'refused'; reason: string } | { kind: 'later'; reason: string; waitMs?: number }

export class Transport {
    readonly #base: string
    readonly #token: string

    constructor(url: string, token: string) {
        this.#base = checkAddress(url)
        this.#token = token
    }

    async send(path: string, body: unknown): Promise<Outcome> {
        let response: Response

        try {
            response = await fetch(`${this.#base}/api/v1/ingest/${path}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${this.#token}`,
                    'Content-Type': 'application/json',
                    'Content-Encoding': 'gzip',
                    'Accept': 'application/json',
                },
                body: new Uint8Array(await compress(JSON.stringify(body))),
                redirect: 'error',
                signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
            })
            await response.body?.cancel()
        } catch {
            return { kind: 'later', reason: 'The monitor cannot be reached' }
        }

        return readOutcome(response)
    }
}

function readOutcome(response: Response): Outcome {
    if (response.ok) {
        return { kind: 'accepted' }
    }

    const reason = `The monitor answered with status ${response.status}`

    if (response.status !== 429 && response.status < 500) {
        return { kind: 'refused', reason }
    }

    const waitSeconds = Number(response.headers.get('Retry-After'))

    return waitSeconds > 0 ? { kind: 'later', reason, waitMs: waitSeconds * 1000 } : { kind: 'later', reason }
}

function checkAddress(url: string): string {
    const address = new URL(url)
    const isSafe = address.protocol === 'https:' || (address.protocol === 'http:' && LOCAL_HOSTS.has(address.hostname))

    if (!isSafe) {
        throw new Error('The url of the monitor has to start with https://')
    }

    return `${address.origin}${address.pathname.replace(/\/+$/, '')}`
}

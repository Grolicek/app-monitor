import { promisify } from 'node:util'
import { gzip } from 'node:zlib'

const compress = promisify(gzip)
const REQUEST_TIMEOUT_MS = 15_000
const STATUSES_ABOUT_CONTENT = new Set([400, 413, 422])
const ESCAPED_BACKSLASH_OR_HALF_CHARACTER = /\\(?:\\|ud[89a-f][0-9a-f]{2})/g
const LOCAL_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]'])

export type Outcome = { kind: 'accepted' } | { kind: 'refused'; reason: string; isAboutContent: boolean } | { kind: 'later'; reason: string; waitMs?: number }

export class Transport {
    readonly #base: string
    readonly #token: string

    constructor(url: string, token: string) {
        this.#base = checkAddress(url)
        this.#token = token
    }

    async send(path: string, body: unknown, key?: string): Promise<Outcome> {
        let text: string
        let response: Response

        try {
            text = toWellFormedJson(body)
        } catch {
            return { kind: 'refused', reason: 'An event cannot be written as JSON', isAboutContent: true }
        }

        try {
            response = await fetch(`${this.#base}/api/v1/ingest/${path}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${this.#token}`,
                    'Content-Type': 'application/json',
                    'Content-Encoding': 'gzip',
                    'Accept': 'application/json',
                    ...(key === undefined ? {} : { 'Idempotency-Key': key }),
                },
                body: new Uint8Array(await compress(text)),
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

/** JSON.stringify writes half of a surrogate pair as an escape, which other languages refuse to read. */
function toWellFormedJson(body: unknown): string {
    return JSON.stringify(body).replace(ESCAPED_BACKSLASH_OR_HALF_CHARACTER, (escape) => escape === '\\\\' ? escape : '\ufffd')
}

function readOutcome(response: Response): Outcome {
    if (response.ok) {
        return { kind: 'accepted' }
    }

    const reason = `The monitor answered with status ${response.status}`

    if (response.status !== 429 && response.status < 500) {
        return { kind: 'refused', reason, isAboutContent: STATUSES_ABOUT_CONTENT.has(response.status) }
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

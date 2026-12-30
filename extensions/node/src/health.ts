import { createHash, timingSafeEqual } from 'node:crypto'
import type { IncomingMessage, ServerResponse } from 'node:http'

const DEFAULT_CACHE_SECONDS = 5
const CHECK_TIMEOUT_MS = 5000
const FORWARDING_HEADERS = ['x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto', 'x-real-ip', 'forwarded', 'via', 'cf-connecting-ip']

export type HealthStatus = 'pass' | 'warn' | 'fail'

export interface HealthResult {
    status: HealthStatus
    observedValue?: string | number | boolean
    observedUnit?: string
    output?: string
}

/** Nothing or `true` passes, `false` or an exception fails. The text of an exception stays private. */
export type HealthCheck = () => HealthResult | boolean | void | Promise<HealthResult | boolean | void>

export interface HealthOptions {
    /** Answer to everybody who sends this bearer token. Without it only the own host gets an answer. */
    token?: string
    release?: string
    cacheSeconds?: number
}

interface HealthDocument {
    status: HealthStatus
    releaseId?: string
    checks: Record<string, (HealthResult & { time: string })[]>
}

export type HealthHandler = (request: IncomingMessage, response: ServerResponse) => void

export function healthReport(checks: Record<string, HealthCheck>, options: HealthOptions = {}): HealthHandler {
    const cacheMs = (options.cacheSeconds ?? DEFAULT_CACHE_SECONDS) * 1000
    let expiresAt = 0
    let report: Promise<HealthDocument> | null = null

    const read = (): Promise<HealthDocument> => {
        if (report === null || expiresAt <= Date.now()) {
            expiresAt = Number.POSITIVE_INFINITY
            report = build(checks, options.release).finally(() => {
                expiresAt = Date.now() + cacheMs
            })
        }

        return report
    }

    return (request, response) => {
        if (!mayRead(request, options.token)) {
            response.writeHead(404).end()

            return
        }

        void read().then((document) => {
            response.writeHead(document.status === 'fail' ? 503 : 200, { 'Content-Type': 'application/health+json', 'Cache-Control': 'no-store' })
            response.end(request.method === 'HEAD' ? undefined : JSON.stringify(document))
        }).catch(() => response.destroy())
    }
}

async function build(checks: Record<string, HealthCheck>, release: string | undefined): Promise<HealthDocument> {
    const results = await Promise.all(Object.entries(checks).map(async ([name, check]) => [name, await run(check)] as const))
    const time = new Date().toISOString()
    const statuses = results.map(([, result]) => result.status)

    return {
        status: statuses.includes('fail') ? 'fail' : statuses.includes('warn') ? 'warn' : 'pass',
        ...(release === undefined ? {} : { releaseId: release }),
        checks: Object.fromEntries(results.map(([name, result]) => [name, [{ ...result, time }]])),
    }
}

async function run(check: HealthCheck): Promise<HealthResult> {
    let timer: NodeJS.Timeout | undefined
    const timeout = new Promise<HealthResult>((resolve) => {
        timer = setTimeout(() => resolve({ status: 'fail', output: 'The check took too long.' }), CHECK_TIMEOUT_MS).unref()
    })

    try {
        const result = await Promise.race([check(), timeout])

        if (typeof result === 'object' && result !== null) {
            return result
        }

        return result === false ? { status: 'fail', output: 'The check failed.' } : { status: 'pass' }
    } catch {
        return { status: 'fail', output: 'The check ended with an error.' }
    } finally {
        clearTimeout(timer)
    }
}

function mayRead(request: IncomingMessage, token: string | undefined): boolean {
    if (token) {
        return isSame(request.headers.authorization ?? '', `Bearer ${token}`)
    }

    return comesFromThisHost(request)
}

/** A proxy on this host also connects from the loopback address, so a forwarded request is refused. */
function comesFromThisHost(request: IncomingMessage): boolean {
    if (FORWARDING_HEADERS.some((header) => request.headers[header] !== undefined)) {
        return false
    }

    const address = (request.socket.remoteAddress ?? '').replace(/^::ffff:/, '')

    return address === '::1' || address.startsWith('127.')
}

function isSame(given: string, expected: string): boolean {
    const digest = (value: string): Buffer => createHash('sha256').update(value).digest()

    return timingSafeEqual(digest(given), digest(expected))
}

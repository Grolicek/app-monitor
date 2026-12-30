import { type EventDetails, Monitor, type MonitorOptions } from './client.js'
import type { Attributes } from './plain.js'

export { Monitor, type EventDetails, type MonitorEvent, type MonitorOptions } from './client.js'
export type { ExceptionDetails, ExceptionFrame } from './exception.js'
export { healthReport, type HealthCheck, type HealthHandler, type HealthOptions, type HealthResult, type HealthStatus } from './health.js'
export type { Attributes } from './plain.js'

let current: Monitor | null = null

/** Connect the service. The functions below do nothing until this was called. */
export function init(options: MonitorOptions): Monitor {
    void current?.close()
    current = new Monitor(options)

    return current
}

export function event(name: string, attributes?: Attributes, details?: EventDetails): void {
    current?.event(name, attributes, details)
}

export function captureException(error: unknown, attributes?: Attributes): void {
    current?.captureException(error, attributes)
}

export function heartbeat(everySeconds?: number): () => void {
    return current?.heartbeat(everySeconds) ?? (() => undefined)
}

export async function flush(timeoutMs?: number): Promise<boolean> {
    return (await current?.flush(timeoutMs)) ?? true
}

export async function close(timeoutMs?: number): Promise<boolean> {
    return (await current?.close(timeoutMs)) ?? true
}

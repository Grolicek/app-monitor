import { randomUUID } from 'node:crypto'
import { hostname } from 'node:os'

import { describeException, type ExceptionDetails } from './exception.js'
import { type Attributes, toPlain } from './plain.js'
import { type Outcome, Transport } from './transport.js'

const FLUSH_AFTER_MS = 5000
const EVENTS_PER_BATCH = 200
const MOST_REFUSALS_PER_BATCH = 32
const DEFAULT_BUFFER_SIZE = 1000
const FIRST_PAUSE_MS = 5000
const LONGEST_PAUSE_MS = 300_000
const DEFAULT_FLUSH_TIMEOUT_MS = 3000
const DEFAULT_HEARTBEAT_SECONDS = 60
const FATAL_EXIT_CODE = 1

type Later = Extract<Outcome, { kind: 'later' }>

/** Events that travel together. The monitor stores a batch once, however often its key arrives. */
interface Batch {
    key: string
    events: MonitorEvent[]
}

export interface MonitorOptions {
    /** Address of the monitor, such as `https://monitor.example.com`. */
    url: string | undefined
    /** Token of the environment. Nothing is sent while it is empty. */
    token: string | undefined
    /** Name of this service. */
    service: string
    release?: string
    /** Events kept while the monitor is away. The oldest ones leave first. */
    bufferSize?: number
    /** Report an uncaught exception, then end the process as Node does. Off by default. */
    captureUncaught?: boolean
    /** Change an event before it leaves, or return `null` to drop it. */
    beforeSend?: (event: MonitorEvent) => MonitorEvent | null
    /** Learn why something could not be sent. */
    onError?: (error: Error) => void
}

export interface MonitorEvent {
    type: 'custom' | 'exception'
    name: string
    status?: string
    durationMs?: number
    occurredAt: string
    release?: string
    host: string
    exception?: ExceptionDetails
    attributes: Attributes
}

export interface EventDetails {
    status?: string
    durationMs?: number
}

function toBatch(events: MonitorEvent[]): Batch {
    return { key: randomUUID(), events }
}

export class Monitor {
    readonly #options: MonitorOptions
    readonly #transport: Transport | null
    readonly #host = hostname()
    readonly #heartbeats = new Set<NodeJS.Timeout>()
    readonly #bufferSize: number
    #events: MonitorEvent[] = []
    #unsent: Batch[] = []
    #timer: NodeJS.Timeout | null = null
    #sending: Promise<void> | null = null
    #failures = 0
    #pausedUntil = 0
    readonly #onUncaught = (error: unknown): void => void this.#endAfter(error)

    constructor(options: MonitorOptions) {
        this.#options = options
        this.#bufferSize = Math.max(1, options.bufferSize ?? DEFAULT_BUFFER_SIZE)
        this.#transport = this.#connect()

        if (options.captureUncaught === true && this.#transport !== null) {
            process.on('uncaughtException', this.#onUncaught)
        }
    }

    event(name: string, attributes: Attributes = {}, details: EventDetails = {}): void {
        this.#guard(() => {
            this.#add({ ...this.#base(attributes), type: 'custom', name: String(name), ...details })
        })
    }

    captureException(error: unknown, attributes: Attributes = {}): void {
        this.#capture(error, attributes, 'handled')
    }

    /**
     * Tell now and from then on that this service is alive. A blocked event loop stops the heartbeat too.
     * Returns a function that ends it.
     */
    heartbeat(everySeconds: number = DEFAULT_HEARTBEAT_SECONDS): () => void {
        const interval = Math.max(1, everySeconds)
        const beat = (): void => void this.#beat(interval)

        if (this.#transport === null) {
            return () => undefined
        }

        beat()
        const timer = setInterval(beat, interval * 1000).unref()
        this.#heartbeats.add(timer)

        return () => {
            clearInterval(timer)
            this.#heartbeats.delete(timer)
        }
    }

    /** Send everything that waits. Answers `false` when something is left after the timeout. */
    async flush(timeoutMs: number = DEFAULT_FLUSH_TIMEOUT_MS): Promise<boolean> {
        this.#pausedUntil = 0
        let timer: NodeJS.Timeout | undefined
        const timeout = new Promise<void>((resolve) => {
            timer = setTimeout(resolve, timeoutMs)
        })
        await Promise.race([this.#drain(), timeout])
        clearTimeout(timer)

        return this.#waiting() === 0 && this.#sending === null
    }

    /** Stop the heartbeat and send the rest. Call it before the service ends. */
    async close(timeoutMs: number = DEFAULT_FLUSH_TIMEOUT_MS): Promise<boolean> {
        this.#heartbeats.forEach((timer) => clearInterval(timer))
        this.#heartbeats.clear()
        process.off('uncaughtException', this.#onUncaught)
        const isEmpty = await this.flush(timeoutMs)
        this.#stopTimer()

        return isEmpty
    }

    #connect(): Transport | null {
        const { url, token } = this.#options

        if (!token) {
            return null
        }

        try {
            return new Transport(url ?? '', token)
        } catch (error) {
            this.#report(error)

            return null
        }
    }

    #capture(error: unknown, attributes: Attributes, status: string): void {
        this.#guard(() => {
            const exception = describeException(error)
            this.#add({ ...this.#base(attributes), type: 'exception', name: exception.class, status, exception })
        })
    }

    #base(attributes: Attributes): Pick<MonitorEvent, 'occurredAt' | 'host' | 'release' | 'attributes'> {
        const { release, service } = this.#options

        return {
            occurredAt: new Date().toISOString(),
            host: this.#host,
            ...(release === undefined ? {} : { release }),
            attributes: { service, ...(toPlain(attributes) as Attributes) },
        }
    }

    #add(event: MonitorEvent): void {
        const changed = this.#options.beforeSend === undefined ? event : this.#options.beforeSend(event)

        if (changed === null) {
            return
        }

        this.#events.push(changed)
        this.#dropOldest()
        this.#schedule(this.#events.length >= EVENTS_PER_BATCH ? 0 : FLUSH_AFTER_MS)
    }

    #dropOldest(): void {
        let surplus = this.#waiting() - this.#bufferSize

        while (surplus > 0) {
            const oldest = this.#unsent[0]?.events ?? this.#events
            surplus -= oldest.splice(0, surplus).length

            if (oldest.length === 0) {
                this.#unsent.shift()
            }
        }
    }

    #waiting(): number {
        return this.#unsent.reduce((total, batch) => total + batch.events.length, this.#events.length)
    }

    #nextBatch(): Batch | undefined {
        return this.#unsent.shift() ?? (this.#events.length > 0 ? toBatch(this.#events.splice(0, EVENTS_PER_BATCH)) : undefined)
    }

    #schedule(delayMs: number): void {
        const isUrgent = delayMs === 0 && this.#pausedUntil <= Date.now()

        if (this.#sending !== null || (this.#timer !== null && !isUrgent)) {
            return
        }

        this.#stopTimer()
        this.#timer = setTimeout(() => void this.#sendBatches(), Math.max(delayMs, this.#pausedUntil - Date.now())).unref()
    }

    #stopTimer(): void {
        if (this.#timer !== null) {
            clearTimeout(this.#timer)
            this.#timer = null
        }
    }

    async #drain(): Promise<void> {
        await this.#sending
        await this.#sendBatches()
    }

    #sendBatches(): Promise<void> {
        this.#stopTimer()
        this.#sending ??= this.#sendAll().finally(() => {
            this.#sending = null

            if (this.#waiting() > 0) {
                this.#schedule(FLUSH_AFTER_MS)
            }
        })

        return this.#sending
    }

    async #sendAll(): Promise<void> {
        for (let batch = this.#nextBatch(); this.#transport !== null && batch !== undefined; batch = this.#nextBatch()) {
            const { unsent, outcome } = await this.#sendBatch(this.#transport, batch)

            if (outcome !== null) {
                this.#unsent.unshift(...unsent)
                this.#dropOldest()
                this.#pause(outcome)

                return
            }

            this.#failures = 0
        }
    }

    /** Halves a refused batch until only the events the monitor cannot read are left out. */
    async #sendBatch(transport: Transport, batch: Batch): Promise<{ unsent: Batch[]; outcome: Later | null }> {
        const parts = [batch]
        let refusals = 0

        for (let part = parts.shift(); part !== undefined; part = parts.shift()) {
            const outcome = await transport.send('events', { events: part.events }, part.key)

            if (outcome.kind === 'later') {
                return { unsent: [part, ...parts], outcome }
            }

            if (outcome.kind === 'accepted') {
                continue
            }

            refusals++

            if (outcome.isAboutContent && part.events.length > 1 && refusals <= MOST_REFUSALS_PER_BATCH) {
                const middle = Math.ceil(part.events.length / 2)
                parts.unshift(toBatch(part.events.slice(0, middle)), toBatch(part.events.slice(middle)))
            } else {
                this.#report(new Error(outcome.reason))
            }
        }

        return { unsent: [], outcome: null }
    }

    #pause(outcome: Later): void {
        const pauseMs = outcome.waitMs ?? FIRST_PAUSE_MS * 2 ** Math.min(this.#failures, 10)
        this.#failures++
        this.#pausedUntil = Date.now() + Math.min(pauseMs, LONGEST_PAUSE_MS)
        this.#report(new Error(outcome.reason))
    }

    async #beat(everySeconds: number): Promise<void> {
        const { service, release } = this.#options
        const outcome = await this.#transport?.send('heartbeat', { service, kind: 'node', expectedEverySeconds: everySeconds, release })

        if (outcome !== undefined && outcome.kind !== 'accepted') {
            this.#report(new Error(outcome.reason))
        }
    }

    async #endAfter(error: unknown): Promise<void> {
        const isHandledByHost = process.listenerCount('uncaughtException') > 1
        this.#capture(error, {}, 'unhandled')

        if (isHandledByHost) {
            return
        }

        console.error(error)
        await this.flush()
        process.exit(FATAL_EXIT_CODE)
    }

    #guard(action: () => void): void {
        if (this.#transport === null) {
            return
        }

        try {
            action()
        } catch (error) {
            this.#report(error)
        }
    }

    #report(error: unknown): void {
        try {
            this.#options.onError?.(error instanceof Error ? error : new Error(String(error)))
        } catch {
            return
        }
    }
}

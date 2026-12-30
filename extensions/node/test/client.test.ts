import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { afterEach, beforeEach, describe, it } from 'node:test'
import { setTimeout as wait } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'

import { captureException, close, event, flush, heartbeat, init, Monitor, type MonitorOptions } from '../src/index.js'
import { FakeMonitor } from './server.js'

const server = new FakeMonitor()
let url = ''
let monitors: Monitor[] = []

function connect(options: Partial<MonitorOptions> = {}): Monitor {
    const monitor = new Monitor({ url, token: 'a-token', service: 'importer', ...options })
    monitors.push(monitor)

    return monitor
}

beforeEach(async () => {
    server.received.length = 0
    server.status = 202
    server.headers = {}
    server.breaksOn = null
    url = await server.start()
})

afterEach(async () => {
    server.status = 202
    await Promise.all(monitors.map((monitor) => monitor.close(500)))
    monitors = []
    await server.stop()
})

describe('events', () => {
    it('sends them together, compressed and with the token', async () => {
        const monitor = connect({ release: 'v1' })
        monitor.event('order.paid', { total: 12.5 }, { durationMs: 20 })
        monitor.event('order.sent')

        assert.equal(await monitor.flush(), true)
        assert.equal(server.received.length, 1)
        assert.equal(server.received[0]?.path, '/api/v1/ingest/events')
        assert.equal(server.received[0]?.headers.authorization, 'Bearer a-token')
        assert.equal(server.received[0]?.headers['content-encoding'], 'gzip')
        const [first] = server.events()
        assert.equal(first?.['type'], 'custom')
        assert.equal(first?.['name'], 'order.paid')
        assert.equal(first?.['release'], 'v1')
        assert.equal(first?.['durationMs'], 20)
        assert.deepEqual(first?.['attributes'], { service: 'importer', total: 12.5 })
    })

    it('describes an exception with readable frames', async () => {
        const monitor = connect()

        class MissingFile extends Error {}
        monitor.captureException(new MissingFile('No file'), { step: 3 })
        monitor.captureException('only text')
        await monitor.flush()
        const [first, second] = server.events()

        assert.equal(first?.['type'], 'exception')
        assert.equal(first?.['status'], 'handled')
        assert.equal(first?.['exception'].class, 'MissingFile')
        assert.equal(first?.['exception'].message, 'No file')
        assert.match(first?.['exception'].file, /test\/client\.test\.js$/)
        assert.ok(first?.['exception'].trace[0].line > 0)
        assert.notEqual(first?.['exception'].trace[0].source, '')
        assert.equal(second?.['exception'].message, 'only text')
    })

    it('accepts values that cannot be written as JSON', async () => {
        const monitor = connect()
        const circle: Record<string, unknown> = { big: 5n, missing: undefined, broken: Number.NaN }
        circle['self'] = circle
        monitor.event('odd', circle)
        monitor.event('hostile', { get value() { throw new Error('No') } })

        assert.equal(await monitor.flush(), true)
        assert.equal(server.events().length, 1)
        assert.equal(server.events()[0]?.['attributes'].big, '5')
    })

    it('sends well formed text only', async () => {
        const monitor = connect({ release: 'v1\ud83d', beforeSend: (entry) => ({ ...entry, status: 'cut \udc00' }) })
        const cut = `${'x'.repeat(1999)}\u{1f600}`
        monitor.event('cut \ud83d', { text: cut, ['key \ud83d']: 1, path: '\\ud83d', whole: '\u{1f600}' })
        monitor.captureException(new Error(`${'x'.repeat(7999)}\u{1f600}`))
        await monitor.flush()

        assert.equal(server.received.length, 1)
        assert.doesNotMatch(server.received[0]?.text.replaceAll('\\\\', '') ?? '', /\\ud[89a-f]/i)
        const [first, second] = server.events()
        assert.equal(first?.['name'], 'cut \ufffd')
        assert.equal(first?.['release'], 'v1\ufffd')
        assert.equal(first?.['status'], 'cut \ufffd')
        assert.deepEqual(first?.['attributes'], { service: 'importer', text: 'x'.repeat(1999), 'key \ufffd': 1, path: '\\ud83d', whole: '\u{1f600}' })
        assert.equal(second?.['exception'].message, 'x'.repeat(7999))
    })

    it('lets the host change and drop events', async () => {
        const monitor = connect({ beforeSend: (entry) => entry.name === 'drop' ? null : { ...entry, name: 'changed' } })
        monitor.event('drop')
        monitor.event('keep')
        await monitor.flush()

        assert.deepEqual(server.events().map((entry) => entry['name']), ['changed'])
    })

    it('sends a large number in batches', async () => {
        const monitor = connect()

        for (let number = 0; number < 450; number++) {
            monitor.event('step', { number })
        }

        assert.equal(await monitor.flush(), true)
        assert.deepEqual(server.received.map((request) => request.body.events?.length), [200, 200, 50])
    })
})

describe('trouble', () => {
    it('keeps the newest events while the monitor is away and sends them later', async () => {
        const errors: string[] = []
        const monitor = connect({ bufferSize: 3, onError: (error) => errors.push(error.message) })
        server.status = 503

        for (let number = 0; number < 10; number++) {
            monitor.event('step', { number })
        }

        assert.equal(await monitor.flush(), false)
        assert.deepEqual(errors, ['The monitor answered with status 503'])
        server.status = 202
        server.received.length = 0
        assert.equal(await monitor.flush(), true)
        assert.deepEqual(server.events().map((entry) => entry['attributes'].number), [7, 8, 9])
    })

    it('sends the same batch with the same key until it is accepted', async () => {
        const monitor = connect()
        server.status = 503
        monitor.event('first')
        await monitor.flush()
        monitor.event('second')
        await monitor.flush()
        server.status = 202
        await monitor.flush()

        const keys = server.received.map((request) => request.headers['idempotency-key'])
        assert.deepEqual(server.received.map((request) => request.body.events?.map((entry) => entry['name'])), [['first'], ['first'], ['first'], ['second']])
        assert.equal(new Set(keys.slice(0, 3)).size, 1)
        assert.equal(new Set(keys).size, 2)
    })

    it('drops what the monitor refuses', async () => {
        const monitor = connect()
        server.status = 422
        monitor.event('step')

        assert.equal(await monitor.flush(), true)
        assert.equal(await monitor.flush(), true)
        assert.equal(server.received.length, 1)
    })

    it('loses only the event the monitor cannot read', async () => {
        const errors: string[] = []
        const monitor = connect({ onError: (error) => errors.push(error.message) })
        server.breaksOn = /"number":77[,}]/

        for (let number = 0; number < 200; number++) {
            monitor.event('step', { number })
        }

        assert.equal(await monitor.flush(), true)
        const arrived = server.received.filter((request) => request.isAccepted).flatMap((request) => request.body.events ?? [])
        assert.deepEqual(arrived.map((entry) => entry['attributes'].number), Array.from({ length: 200 }, (_, number) => number).filter((number) => number !== 77))
        assert.deepEqual(errors, ['The monitor answered with status 400'])
        assert.ok(server.received.length < 20)
    })

    it('gives up on a batch when the monitor refuses every part of it', async () => {
        const monitor = connect()
        server.breaksOn = /./

        for (let number = 0; number < 200; number++) {
            monitor.event('step', { number })
        }

        assert.equal(await monitor.flush(), true)
        assert.ok(server.received.length < 80)
    })

    it('keeps the untried parts of a batch while the monitor is away', async () => {
        const monitor = connect()
        server.breaksOn = /"number":[0-9]+.*"number":[0-9]+/

        for (let number = 0; number < 4; number++) {
            monitor.event('step', { number })
        }

        const flushing = monitor.flush()
        for (let round = 0; round < 2000 && server.received.length < 2; round++) {
            await wait(1)
        }

        server.status = 503
        assert.equal(await flushing, false)
        server.breaksOn = null
        server.status = 202
        assert.equal(await monitor.flush(), true)
        const arrived = server.received.filter((request) => request.isAccepted).flatMap((request) => request.body.events ?? [])
        assert.deepEqual(arrived.map((entry) => entry['attributes'].number), [0, 1, 2, 3])
    })

    it('drops an event that a callback made unreadable and sends the others', async () => {
        const monitor = connect({ beforeSend: (entry) => entry.name === 'odd' ? { ...entry, attributes: { big: 5n } } : entry })
        monitor.event('step')
        monitor.event('odd')
        monitor.event('step')

        assert.equal(await monitor.flush(), true)
        assert.equal(server.events().length, 2)
    })

    it('never throws, not even through the callbacks of the host', async () => {
        await server.stop()
        const monitor = connect({ onError: () => { throw new Error('Broken callback') }, beforeSend: (entry) => entry })
        monitor.event('step')
        monitor.heartbeat(1)

        assert.equal(await monitor.flush(1000), false)
    })

    it('gives up after the time limit', async () => {
        const monitor = connect()
        const original = globalThis.fetch
        globalThis.fetch = () => wait(300).then(() => new Response('', { status: 202 }))
        monitor.event('step')
        const startedAt = Date.now()

        assert.equal(await monitor.flush(50), false)
        assert.ok(Date.now() - startedAt < 250)
        await wait(300)
        globalThis.fetch = original
    })

    it('stays silent without a token and refuses an unsafe address', async () => {
        const errors: string[] = []
        const silent = connect({ token: undefined })
        const unsafe = connect({ url: 'http://monitor.example.com', onError: (error) => errors.push(error.message) })
        silent.event('step')
        unsafe.event('step')
        silent.heartbeat()()

        assert.equal(await silent.flush(), true)
        assert.equal(await unsafe.flush(), true)
        assert.equal(server.received.length, 0)
        assert.deepEqual(errors, ['The url of the monitor has to start with https://'])
    })
})

describe('heartbeat', () => {
    it('beats at once and again until it is stopped', async () => {
        const stop = connect({ release: 'v1' }).heartbeat(1)
        await wait(1300)
        stop()
        const beats = server.received.length
        await wait(1100)

        assert.equal(beats, 2)
        assert.equal(server.received.length, beats)
        assert.equal(server.received[0]?.path, '/api/v1/ingest/heartbeat')
        assert.deepEqual(server.received[0]?.body, { service: 'importer', kind: 'node', expectedEverySeconds: 1, release: 'v1' })
    })
})

describe('shared functions', () => {
    it('do nothing before the start and use the last connection after it', async () => {
        event('early')
        captureException(new Error('early'))
        heartbeat()()
        assert.equal(await flush(), true)

        init({ url, token: 'a-token', service: 'importer' })
        event('order.paid')
        assert.equal(await close(), true)
        assert.deepEqual(server.events().map((entry) => entry['name']), ['order.paid'])
    })
})

describe('the process', () => {
    const library = new URL('../src/index.js', import.meta.url).href

    async function run(script: string): Promise<{ code: number | null; error: string; tookMs: number }> {
        const startedAt = Date.now()
        const child = spawn(process.execPath, ['--input-type=module', '-e', script], { cwd: fileURLToPath(new URL('.', import.meta.url)) })
        let error = ''
        child.stderr.on('data', (chunk: Buffer) => { error += chunk.toString() })
        const code = await new Promise<number | null>((resolve) => child.on('close', resolve))

        return { code, error, tookMs: Date.now() - startedAt }
    }

    it('ends on its own although events and a heartbeat wait', async () => {
        const result = await run(`import { init } from '${library}'
            const monitor = init({ url: '${url}', token: 'a', service: 's' })
            monitor.event('step')
            monitor.heartbeat(60)`)

        assert.equal(result.code, 0)
        assert.ok(result.tookMs < 4000)
    })

    it('reports an uncaught exception when asked and still fails', async () => {
        const result = await run(`import { init } from '${library}'
            init({ url: '${url}', token: 'a', service: 's', captureUncaught: true })
            Promise.reject(new TypeError('Nobody caught me'))`)

        assert.equal(result.code, 1)
        assert.match(result.error, /Nobody caught me/)
        assert.equal(server.events()[0]?.['status'], 'unhandled')
        assert.equal(server.events()[0]?.['exception'].class, 'TypeError')
    })
})

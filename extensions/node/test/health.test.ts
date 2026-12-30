import assert from 'node:assert/strict'
import { createServer, type Server } from 'node:http'
import type { AddressInfo } from 'node:net'
import { afterEach, it } from 'node:test'

import { healthReport, type HealthCheck, type HealthOptions } from '../src/index.js'

let server: Server | undefined

async function read(checks: Record<string, HealthCheck>, options: HealthOptions = {}, headers: Record<string, string> = {}): Promise<{ response: Response; body: any }> {
    if (server === undefined) {
        server = createServer(healthReport(checks, options))
        await new Promise<void>((resolve) => server?.listen(0, '127.0.0.1', resolve))
    }

    const response = await fetch(`http://127.0.0.1:${(server.address() as AddressInfo).port}`, { headers })
    const text = await response.text()

    return { response, body: text === '' ? null : JSON.parse(text) }
}

afterEach(async () => {
    server?.closeAllConnections()
    await new Promise<void>((resolve) => server?.close(() => resolve()) ?? resolve())
    server = undefined
})

it('reports passing checks', async () => {
    const { response, body } = await read({
        'database:connection': () => undefined,
        'queue:size': async () => ({ status: 'warn', observedValue: 120, observedUnit: 'jobs' }),
    }, { release: 'v1' })

    assert.equal(response.status, 200)
    assert.equal(response.headers.get('content-type'), 'application/health+json')
    assert.equal(body.status, 'warn')
    assert.equal(body.releaseId, 'v1')
    assert.equal(body.checks['database:connection'][0].status, 'pass')
    assert.equal(body.checks['queue:size'][0].observedValue, 120)
})

it('fails without telling the text of an exception', async () => {
    const { response, body } = await read({ database: () => { throw new Error('password=hunter2') } })

    assert.equal(response.status, 503)
    assert.equal(body.status, 'fail')
    assert.doesNotMatch(JSON.stringify(body), /hunter2/)
})

it('runs the checks once for many readers', async () => {
    let runs = 0
    const checks = { database: async (): Promise<boolean> => { runs++; return true } }
    await read(checks)
    await Promise.all([read(checks), read(checks), read(checks)])

    assert.equal(runs, 1)
})

it('hides from a proxy without a token', async () => {
    const { response } = await read({}, {}, { 'X-Forwarded-For': '203.0.113.5' })

    assert.equal(response.status, 404)
})

it('asks for the token when there is one', async () => {
    const options = { token: 'health-token' }

    assert.equal((await read({}, options)).response.status, 404)
    assert.equal((await read({}, options, { Authorization: 'Bearer wrong' })).response.status, 404)
    assert.equal((await read({}, options, { 'Authorization': 'Bearer health-token', 'X-Forwarded-For': '203.0.113.5' })).response.status, 200)
})

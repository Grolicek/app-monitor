import { createServer, type IncomingHttpHeaders, type Server } from 'node:http'
import type { AddressInfo } from 'node:net'
import { gunzipSync } from 'node:zlib'

export interface Received {
    path: string
    headers: IncomingHttpHeaders
    isAccepted: boolean
    text: string
    body: { events?: Record<string, any>[] } & Record<string, unknown>
}

export class FakeMonitor {
    readonly received: Received[] = []
    status = 202
    headers: Record<string, string> = {}
    /** Status 400 for a request whose text matches, as the real monitor answers to a broken event. */
    breaksOn: RegExp | null = null
    #server: Server | null = null

    async start(): Promise<string> {
        this.#server = createServer((request, response) => {
            const chunks: Buffer[] = []
            request.on('data', (chunk: Buffer) => chunks.push(chunk))
            request.on('end', () => {
                const text = gunzipSync(Buffer.concat(chunks)).toString()
                const isBroken = this.breaksOn?.test(text) ?? false
                this.received.push({ path: request.url ?? '', headers: request.headers, isAccepted: !isBroken && this.status < 300, text, body: JSON.parse(text) })
                response.writeHead(isBroken ? 400 : this.status, this.headers).end('{}')
            })
        })
        await new Promise<void>((resolve) => this.#server?.listen(0, '127.0.0.1', resolve))

        return `http://127.0.0.1:${(this.#server.address() as AddressInfo).port}`
    }

    async stop(): Promise<void> {
        this.#server?.closeAllConnections()
        await new Promise<void>((resolve) => this.#server?.close(() => resolve()) ?? resolve())
    }

    events(): Record<string, any>[] {
        return this.received.flatMap((request) => request.body.events ?? [])
    }
}

# Node extension

Connects a Node service to the monitor. It has no dependencies, works in the background and never throws into the service. It needs Node 20.

## Install

```bash
npm install @monitor/node
```

```js
import { init, event, captureException, heartbeat, close } from '@monitor/node'

init({
    url: process.env.MONITOR_URL,
    token: process.env.MONITOR_TOKEN,
    service: 'importer',
    release: process.env.RELEASE,
})

heartbeat(60)
event('import.finished', { rows: 1200 }, { durationMs: 850 })

try {
    await run()
} catch (error) {
    captureException(error, { file: 'orders.csv' })
}

process.once('SIGTERM', async () => {
    await close()
    process.exit(0)
})
```

Nothing is sent while the token is empty. Events leave every five seconds in one compressed request. While the monitor is away, the newest 1000 of them wait in memory. A request that got no answer is sent again with the same `Idempotency-Key`, so the monitor stores its events once. Call `close` before the service ends to send the rest.

## Options

| Option | Meaning |
|---|---|
| `captureUncaught` | Reports an uncaught exception before the process ends. It is off by default. |
| `beforeSend` | Changes an event, or drops it by returning `null`. |
| `bufferSize` | Number of events that wait in memory. |
| `onError` | Receives the reason when something could not be sent. |

## Health

```js
import { createServer } from 'node:http'
import { healthReport } from '@monitor/node'

const health = healthReport({
    'database:connection': async () => { await database.query('select 1') },
    'queue:size': () => ({ status: 'warn', observedValue: 120, observedUnit: 'jobs' }),
}, { token: process.env.HEALTH_TOKEN })

createServer(health).listen(8081)
```

A check passes when it returns nothing or `true`, and fails when it returns `false` or throws. The report answers only to its own host until a token is set. Run the tests with `npm test`.

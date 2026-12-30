import { fileURLToPath } from 'node:url'

import { shorten } from './plain.js'

const MAXIMUM_FRAMES = 60
const LONGEST_MESSAGE = 8000
const FRAME = /^\s*at (?:(.+?) \()?(.+?):(\d+):\d+\)?$/

export interface ExceptionFrame {
    file: string
    line: number
    source: string
}

export interface ExceptionDetails {
    class: string
    message: string
    file: string
    line: number
    trace: ExceptionFrame[]
}

export function describeException(thrown: unknown): ExceptionDetails {
    const error = thrown instanceof Error ? thrown : new Error(typeof thrown === 'string' ? thrown : 'A value that is no error was thrown')
    const trace = readFrames(thrown instanceof Error ? error.stack : undefined)

    return {
        class: error.constructor.name === 'Error' ? error.name : error.constructor.name,
        message: shorten(error.message, LONGEST_MESSAGE),
        file: trace[0]?.file ?? '',
        line: trace[0]?.line ?? 0,
        trace,
    }
}

function readFrames(stack: string | undefined): ExceptionFrame[] {
    const frames: ExceptionFrame[] = []

    for (const line of (stack ?? '').split('\n')) {
        const match = FRAME.exec(line)

        if (match !== null) {
            frames.push({ file: relative(match[2] ?? ''), line: Number(match[3]), source: match[1] ?? '<anonymous>' })
        }

        if (frames.length >= MAXIMUM_FRAMES) {
            break
        }
    }

    return frames
}

function relative(location: string): string {
    const file = (location.startsWith('file://') ? fileURLToPath(location) : location).replaceAll('\\', '/')
    const root = `${process.cwd().replaceAll('\\', '/')}/`

    return file.startsWith(root) ? file.slice(root.length) : file
}

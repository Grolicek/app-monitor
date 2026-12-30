const MAXIMUM_ENTRIES = 50
const MAXIMUM_DEPTH = 4
const LONGEST_TEXT = 2000

export type Attributes = Record<string, unknown>

/** Shortens a text without cutting a character in half. */
export function shorten(text: string, maximum: number): string {
    const isInsideCharacter = /[\ud800-\udbff]/.test(text.charAt(maximum - 1)) && text.length > maximum

    return text.slice(0, isInsideCharacter ? maximum - 1 : maximum)
}

/** Turns attributes into plain values right away, so that nothing of the host stays in memory. */
export function toPlain(value: unknown, depth = 0): unknown {
    if (typeof value === 'string') {
        return shorten(value, LONGEST_TEXT)
    }

    if (value === null || value === undefined || typeof value === 'boolean') {
        return value ?? null
    }

    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : String(value)
    }

    if (typeof value === 'bigint') {
        return value.toString()
    }

    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value.toISOString()
    }

    if (value instanceof Error) {
        return shorten(`${value.name}: ${value.message}`, LONGEST_TEXT)
    }

    if (typeof value !== 'object') {
        return `[${typeof value}]`
    }

    if (depth >= MAXIMUM_DEPTH) {
        return '[object]'
    }

    if (Array.isArray(value)) {
        return value.slice(0, MAXIMUM_ENTRIES).map((entry) => toPlain(entry, depth + 1))
    }

    return toPlainObject(value, depth + 1)
}

function toPlainObject(value: object, depth: number): Attributes {
    const plain: Attributes = {}

    for (const key of Object.keys(value).slice(0, MAXIMUM_ENTRIES)) {
        plain[key] = toPlain((value as Attributes)[key], depth)
    }

    return plain
}

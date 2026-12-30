import type { Fact, TraceFrame } from '@/api/types';
import { humanize } from './words';

const SHOWN_ELSEWHERE = new Set(['trace']);

function isFrame(value: unknown): value is TraceFrame {
    return typeof value === 'object' && value !== null && typeof (value as TraceFrame).file === 'string';
}

export function readTrace(payload: Record<string, unknown>): TraceFrame[] {
    const nested = payload.exception as Record<string, unknown> | null | undefined;
    const trace = Array.isArray(payload.trace) ? payload.trace : nested?.trace;

    if (!Array.isArray(trace)) {
        return [];
    }

    return trace.filter(isFrame).map((frame) => ({
        file: frame.file,
        source: frame.source ?? '',
        code: frame.code ?? null,
        isApplication: frame.isApplication ?? false,
    }));
}

function asText(value: unknown): string {
    if (typeof value === 'string') {
        return value;
    }

    if (typeof value === 'number' || typeof value === 'boolean') {
        return String(value);
    }

    return JSON.stringify(value, null, 2);
}

export function payloadFacts(payload: Record<string, unknown>): Fact[] {
    return Object.entries(payload)
        .filter(([key, value]) => !SHOWN_ELSEWHERE.has(key) && value !== null && value !== '' && value !== undefined)
        .filter(([, value]) => !(Array.isArray(value) && value.length === 0))
        .map(([key, value]) => ({ label: humanize(key), value: asText(value) }));
}

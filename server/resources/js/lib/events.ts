import type { EventSummary } from '@/api/types';

const FAILED = new Set(['failed', 'error', 'unhandled', 'missed', 'timeout']);

export function isFailedEvent(event: Pick<EventSummary, 'status' | 'statusCode'>): boolean {
    return (event.statusCode ?? 0) >= 500 || FAILED.has(event.status ?? '');
}

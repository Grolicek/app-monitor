import type { Status } from '@/api/types';

const ORDER: Status[] = ['critical', 'silent', 'warning', 'unknown', 'ok'];

export function worstStatus(entries: { status: Status }[]): Status {
    return ORDER.find((status) => entries.some((entry) => entry.status === status)) ?? 'unknown';
}

export function sortBySeverity<T extends { status: Status; name: string }>(entries: T[]): T[] {
    return [...entries].sort(
        (left, right) =>
            ORDER.indexOf(left.status) - ORDER.indexOf(right.status) || left.name.localeCompare(right.name),
    );
}

import type { AuditEntry } from '@/api/types';

export interface AuditDay {
    day: string;
    entries: AuditEntry[];
}

/** Entries come newest first, so every day is one unbroken group. */
export function groupByDay(entries: AuditEntry[], dayOf: (time: string) => string): AuditDay[] {
    const days: AuditDay[] = [];

    for (const entry of entries) {
        const day = dayOf(entry.createdAt);
        const last = days.at(-1);

        if (last?.day === day) {
            last.entries.push(entry);
        } else {
            days.push({ day, entries: [entry] });
        }
    }

    return days;
}

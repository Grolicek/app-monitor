import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createFormat } from '@/lib/format';
import { timeTicks } from '@/lib/series';
import { hourTicks, nightBands, stripStart } from '@/lib/strip';

const HOUR = 3_600_000;
const DAY = 24 * HOUR;
const original = process.env.TZ;
const clockOf = (date: Date): string => `${date.getHours()}:${String(date.getMinutes()).padStart(2, '0')}`;

function useZone(zone: string): void {
    beforeEach(() => {
        process.env.TZ = zone;
    });
    afterEach(() => {
        process.env.TZ = original;
    });
}

describe('a zone with half an hour', () => {
    useZone('Asia/Kolkata');

    it('starts the strip where the hourly slots of the server start', () => {
        expect(stripStart(new Date('2026-05-04T07:20:00Z')).toISOString()).toBe('2026-05-03T08:00:00.000Z');
    });

    it('puts ticks and nights on the clock on the wall, not on the slots', () => {
        const start = new Date('2026-05-03T08:00:00Z');
        const ticks = hourTicks(start, 3);

        expect(ticks.map((tick) => clockOf(tick.startsAt))).toEqual([
            '15:00',
            '18:00',
            '21:00',
            '0:00',
            '3:00',
            '6:00',
            '9:00',
            '12:00',
        ]);
        expect(ticks[0]?.position).toBeCloseTo(1.5 / 24);
        expect(nightBands(start)).toEqual([{ from: 8.5 / 24, to: 16.5 / 24 }]);
    });

    it('puts chart ticks on full hours', () => {
        const from = Date.parse('2026-05-04T01:15:00Z');

        expect(timeTicks(from, from + DAY, 8).every((tick) => tick.getMinutes() === 0)).toBe(true);
    });
});

describe('a zone with 45 minutes', () => {
    useZone('Asia/Kathmandu');

    it('finds the full hours between the slots', () => {
        const ticks = hourTicks(new Date('2026-05-03T08:00:00Z'), 3);

        expect(ticks).toHaveLength(8);
        expect(ticks.every((tick) => tick.startsAt.getMinutes() === 0)).toBe(true);
    });
});

describe('the night of a clock change', () => {
    useZone('Europe/Bratislava');
    const autumn = Date.parse('2026-10-24T12:00:00Z');
    const spring = Date.parse('2026-03-28T12:00:00Z');

    it.each([
        ['autumn', autumn, 9 / 24],
        ['spring', spring, 7 / 24],
    ])('shades the real length of the night in %s', (_, start, length) => {
        const [band] = nightBands(new Date(start));

        expect((band?.to ?? 0) - (band?.from ?? 0)).toBeCloseTo(length);
    });

    it.each([autumn, spring])('keeps ticks on the same clock times', (start) => {
        const shown = timeTicks(start, start + DAY, 8).map(clockOf);

        expect(shown.every((clock) => Number(clock.split(':')[0]) % 3 === 0 && clock.endsWith(':00'))).toBe(true);
        expect(hourTicks(new Date(start), 3).every((tick) => tick.startsAt.getHours() % 3 === 0)).toBe(true);
    });

    it.each([autumn, spring])('keeps the ticks of a week on midnight, one for each day', (start) => {
        const ticks = timeTicks(start - 3 * DAY, start + 4 * DAY, 8);

        expect(ticks.every((tick) => clockOf(tick) === '0:00')).toBe(true);
        expect(new Set(ticks.map((tick) => tick.getDate())).size).toBe(ticks.length);
    });

    it('names the zone while a clock time is ambiguous', () => {
        const format = createFormat('en-GB');

        expect(['2026-10-25T00:15:00Z', '2026-10-25T01:15:00Z', '2026-10-25T02:15:00Z'].map(format.clock)).toEqual([
            '02:15 CEST',
            '02:15 CET',
            '03:15',
        ]);
        expect(format.moment('2026-10-25T01:15:00Z')).toContain('CET');
        expect(format.moment('2026-05-04T01:15:00Z')).not.toContain('CEST');
    });
});

describe('a zone that changes its clock at midnight', () => {
    useZone('America/Havana');

    it('shows a repeated midnight once', () => {
        const ticks = hourTicks(new Date('2026-10-31T14:00:00Z'), 3);

        expect(ticks.filter((tick) => tick.isMidnight)).toHaveLength(1);
    });
});

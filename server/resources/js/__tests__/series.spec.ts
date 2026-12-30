import { describe, expect, it } from 'vitest';
import { linePath, timeTicks } from '@/lib/series';

describe('linePath', () => {
    it('breaks the line where a value is missing', () => {
        expect(linePath([1, 1, null, 1, 1], 1, 50, 10, 10).match(/M/g)).toHaveLength(2);
    });

    it('shows a lonely value as a short stroke', () => {
        expect(linePath([null, 1, null], 1, 30, 10, 10)).toBe('M14 0H16');
    });
});

describe('timeTicks', () => {
    const from = Date.parse('2026-05-04T01:12:00Z');

    it('puts ticks on full hours', () => {
        const ticks = timeTicks(from, from + 24 * 3_600_000, 8);

        expect(ticks[0]?.toISOString()).toBe('2026-05-04T03:00:00.000Z');
        expect(ticks.length).toBeLessThanOrEqual(8);
    });

    it('puts ticks on midnights for a month', () => {
        expect(timeTicks(from, from + 30 * 86_400_000, 6).every((tick) => tick.getHours() === 0)).toBe(true);
    });
});

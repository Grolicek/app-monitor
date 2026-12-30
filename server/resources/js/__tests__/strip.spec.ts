import { describe, expect, it } from 'vitest';
import { closeToBaseline, niceMaximum, nightBands, positionOf, stepPath, stripStart, thinOut } from '@/lib/strip';

describe('the strip of 24 hours', () => {
    const start = stripStart(new Date('2026-05-04T07:20:00Z'));

    it('starts 23 full hours before the running hour', () => {
        expect(start.toISOString()).toBe('2026-05-03T08:00:00.000Z');
    });

    it('places a moment as a share of the strip and leaves out older ones', () => {
        expect(positionOf(start, '2026-05-03T20:00:00Z')).toBe(0.5);
        expect(positionOf(start, '2026-05-03T07:00:00Z')).toBeNull();
    });

    it('shades one unbroken night', () => {
        expect(nightBands(start)).toEqual([{ from: 14 / 24, to: 22 / 24 }]);
    });

    it('splits the night when the strip starts within it', () => {
        expect(nightBands(new Date('2026-05-04T02:00:00Z'))).toHaveLength(2);
    });
});

describe('chart geometry', () => {
    it('draws one step for each value and closes it at the baseline', () => {
        const path = stepPath([0, 5, 10], 10, 30, 20, 10);

        expect(path).toBe('M0 20H10V15H20V10H30');
        expect(closeToBaseline(path, 20)).toBe('M0 20H10V15H20V10H30V20H0Z');
    });

    it('survives an empty series and a series of zeros', () => {
        expect(stepPath([], 0, 30, 20, 10)).toBe('');
        expect(stepPath([0, 0], 0, 30, 20, 10)).toBe('M0 20H15V20H30');
    });

    it('keeps the peaks when it draws fewer steps', () => {
        expect(thinOut([1, 9, 2, 3, 8], 3)).toEqual([9, 3, 8]);
        expect(thinOut([1, 2], 3)).toEqual([1, 2]);
    });

    it('rounds an axis up to a clean number', () => {
        expect([0, 1, 7, 23, 3100].map(niceMaximum)).toEqual([1, 1, 8, 30, 4000]);
    });
});

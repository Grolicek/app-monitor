import { describe, expect, it } from 'vitest';
import { groupMarks } from '@/lib/marks';

const at = (...positions: number[]) => positions.map((position) => ({ position }));
const sizeOf = (marks: unknown[]): number => (marks.length === 1 ? 20 : 40);
const shape = (positions: number[], width = 1000) =>
    groupMarks(at(...positions), width, sizeOf).map((group) => [group.marks.length, Math.round(group.x)]);

describe('marks on a strip', () => {
    it('stay alone while they do not touch', () => {
        expect(shape([0.5, 0.1])).toEqual([
            [1, 100],
            [1, 500],
        ]);
    });

    it('become one group in their middle when they touch', () => {
        expect(shape([0.5, 0.51, 0.52, 0.9])).toEqual([
            [3, 510],
            [1, 900],
        ]);
    });

    it('take in a neighbour that the wider group reaches', () => {
        expect(shape([0.5, 0.51, 0.535])).toEqual([[3, 518]]);
        expect(shape([0.476, 0.5, 0.51])).toEqual([[3, 493]]);
    });

    it('stay inside the strip and never overlap', () => {
        expect(shape([0, 1])).toEqual([
            [1, 10],
            [1, 990],
        ]);
        const crowded = groupMarks(
            at(...Array.from({ length: 60 }, (_, index) => ((index * 7919) % 997) / 997)),
            300,
            sizeOf,
        );
        const ends = crowded.map((group) => [group.x - group.size / 2, group.x + group.size / 2] as const);
        expect(ends.every(([start], index) => index === 0 || start > (ends[index - 1]?.[1] ?? 0))).toBe(true);
        expect(crowded.reduce((total, group) => total + group.marks.length, 0)).toBe(60);
    });
});

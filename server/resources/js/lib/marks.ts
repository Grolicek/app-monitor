export interface MarkGroup<T> {
    marks: T[];
    /** Middle of the group in pixels, kept inside the width. */
    x: number;
    size: number;
}

export interface MarkRun<T> {
    isRelease: boolean;
    marks: T[];
}

const GAP = 3;
const MOST_RUNS = 4;

/**
 * Splits joined marks into neighbours of one kind, so a reader sees what came before a release and what after it. Too
 * many changes of kind end as three parts, split at the first release.
 */
export function runsOf<T extends { release?: unknown }>(marks: T[]): MarkRun<T>[] {
    const runs: MarkRun<T>[] = [];

    for (const mark of marks) {
        const isRelease = mark.release !== undefined;
        const last = runs.at(-1);

        if (last?.isRelease === isRelease) {
            last.marks.push(mark);
        } else {
            runs.push({ isRelease, marks: [mark] });
        }
    }

    return runs.length > MOST_RUNS ? aroundFirstRelease(marks) : runs;
}

function aroundFirstRelease<T extends { release?: unknown }>(marks: T[]): MarkRun<T>[] {
    const first = marks.findIndex((mark) => mark.release !== undefined);
    const isProblem = (mark: T): boolean => mark.release === undefined;

    return [
        { isRelease: false, marks: marks.slice(0, first) },
        { isRelease: true, marks: marks.filter((mark) => !isProblem(mark)) },
        { isRelease: false, marks: marks.slice(first).filter(isProblem) },
    ].filter((run) => run.marks.length > 0);
}

/** Joins marks that would touch each other. Joined marks need more room, so a group can reach the next one. */
export function groupMarks<T extends { position: number }>(
    marks: T[],
    width: number,
    sizeOf: (marks: T[]) => number,
): MarkGroup<T>[] {
    const groups: MarkGroup<T>[] = [];

    for (const mark of marks.toSorted((left, right) => left.position - right.position)) {
        let group = place([mark], width, sizeOf);

        for (
            let previous = groups.at(-1);
            previous !== undefined && endOf(previous) + GAP > startOf(group);
            previous = groups.at(-1)
        ) {
            groups.pop();
            group = place([...previous.marks, ...group.marks], width, sizeOf);
        }

        groups.push(group);
    }

    return groups;
}

function place<T extends { position: number }>(
    marks: T[],
    width: number,
    sizeOf: (marks: T[]) => number,
): MarkGroup<T> {
    const size = sizeOf(marks);
    const middle = (((marks[0]?.position ?? 0) + (marks.at(-1)?.position ?? 0)) / 2) * width;

    return { marks, size, x: Math.max(size / 2, Math.min(width - size / 2, middle)) };
}

function startOf(group: MarkGroup<unknown>): number {
    return group.x - group.size / 2;
}

function endOf(group: MarkGroup<unknown>): number {
    return group.x + group.size / 2;
}

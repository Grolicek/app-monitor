export interface MarkGroup<T> {
    marks: T[];
    /** Middle of the group in pixels, kept inside the width. */
    x: number;
    size: number;
}

const GAP = 3;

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

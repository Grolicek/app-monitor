import type { ProblemSummary, Status } from '@/api/types';

export function markOf(problem: Pick<ProblemSummary, 'severity' | 'state' | 'kind'>): Status {
    if (problem.state === 'resolved') {
        return 'ok';
    }

    if (problem.state === 'muted') {
        return 'unknown';
    }

    return problem.kind === 'silence' ? 'silent' : problem.severity;
}

const FROM_WORST: Status[] = ['critical', 'warning', 'silent', 'unknown', 'ok'];

export function worstMark(problems: Pick<ProblemSummary, 'severity' | 'state' | 'kind'>[]): Status | null {
    const marks = new Set(problems.map(markOf));

    return FROM_WORST.find((mark) => marks.has(mark)) ?? null;
}

export function placeName(problem: Pick<ProblemSummary, 'place'>): string {
    return `${problem.place.projectName} ${problem.place.environmentName}`;
}

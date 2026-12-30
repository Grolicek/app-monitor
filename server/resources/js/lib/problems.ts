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

export function placeName(problem: Pick<ProblemSummary, 'place'>): string {
    return `${problem.place.projectName} ${problem.place.environmentName}`;
}

import type { Overview, ProblemSummary, Severity } from '@/api/types';

export type VerdictTone = 'empty' | 'healthy' | 'handled' | 'warning' | 'critical';

export interface Verdict {
    tone: VerdictTone;
    first: ProblemSummary | null;
    rest: ProblemSummary[];
}

function isWaitingForSomeone(problem: ProblemSummary): boolean {
    return problem.state === 'open';
}

export function waitingCounts(overview: Overview): Record<Severity, number> {
    const { counts, problems } = overview;
    const inHand = (severity: Severity): number =>
        problems.filter((problem) => problem.severity === severity && !isWaitingForSomeone(problem)).length;

    return {
        critical: Math.max(0, counts.critical - inHand('critical')),
        warning: Math.max(0, counts.warning - inHand('warning')),
    };
}

export function judge(overview: Overview): Verdict {
    const { problems, counts } = overview;

    if (counts.environments === 0) {
        return { tone: 'empty', first: null, rest: [] };
    }

    const waiting = problems.filter(isWaitingForSomeone);
    const first = waiting.find((problem) => problem.severity === 'critical') ?? waiting[0] ?? null;

    if (first === null) {
        return { tone: problems.length === 0 ? 'healthy' : 'handled', first: null, rest: problems };
    }

    return {
        tone: first.severity,
        first,
        rest: problems.filter((problem) => problem.id !== first.id),
    };
}

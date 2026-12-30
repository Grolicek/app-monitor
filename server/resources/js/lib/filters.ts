import type { LocationQuery, LocationQueryRaw } from 'vue-router';
import type { ProblemFilters } from '@/api/endpoints';

export const PROBLEM_KINDS = [
    'exception',
    'failed_job',
    'stuck_queue',
    'scheduled_task',
    'silence',
    'health',
    'server_errors',
    'slow_route',
    'certificate',
    'check',
] as const;

const FILTER_NAMES = ['state', 'severity', 'kind', 'project', 'environment', 'owner', 'search'] as const;

export function readFilters(query: LocationQuery): ProblemFilters {
    const filters: ProblemFilters = {};

    for (const name of FILTER_NAMES) {
        const value = query[name];

        if (typeof value === 'string' && value !== '') {
            filters[name] = value;
        }
    }

    return filters;
}

export function changeFilter(query: LocationQuery, name: keyof ProblemFilters, value: string): LocationQueryRaw {
    const others = Object.fromEntries(Object.entries(query).filter(([key]) => key !== name));

    return value === '' ? others : { ...others, [name]: value };
}

export function countNarrowing(filters: ProblemFilters): number {
    return FILTER_NAMES.filter((name) => name !== 'state' && filters[name] !== undefined).length;
}

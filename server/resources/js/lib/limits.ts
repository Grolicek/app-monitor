export interface LimitGroup {
    key: string;
    names: string[];
}

export const LIMIT_GROUPS: LimitGroup[] = [
    { key: 'services', names: ['silence_minutes', 'health_warning_minutes', 'health_critical_minutes'] },
    {
        key: 'jobs',
        names: [
            'queue_warning_seconds',
            'queue_critical_seconds',
            'job_failures_critical_per_hour',
            'task_late_minutes',
            'task_critical_failures',
        ],
    },
    {
        key: 'requests',
        names: [
            'server_error_warning_percent',
            'server_error_warning_count',
            'server_error_critical_percent',
            'server_error_critical_count',
            'slow_route_milliseconds',
            'slow_route_minutes',
        ],
    },
    { key: 'exceptions', names: ['exception_critical_count', 'exception_critical_minutes'] },
    { key: 'certificates', names: ['certificate_warning_days', 'certificate_critical_days'] },
];

const UNITS = ['minutes', 'seconds', 'milliseconds', 'percent', 'days'];

export function unitOf(name: string): string | null {
    const last = name.split('_').at(-1) ?? '';

    return UNITS.includes(last) ? last : null;
}

export function groupLimits(defaults: Record<string, number>): LimitGroup[] {
    const known = new Set(LIMIT_GROUPS.flatMap((group) => group.names));
    const groups = LIMIT_GROUPS.map((group) => ({ ...group, names: group.names.filter((name) => name in defaults) }));
    const others = Object.keys(defaults).filter((name) => !known.has(name));

    return [...groups, { key: 'others', names: others }].filter((group) => group.names.length > 0);
}

export function parseLimit(value: string): number | null {
    const text = value.trim().replace(',', '.');
    const number = Number(text);

    return text === '' || !Number.isFinite(number) || number < 0 ? null : number;
}

export function changedLimits(
    values: Record<string, string>,
    defaults: Record<string, number>,
): Record<string, number> {
    const changed: Record<string, number> = {};

    for (const [name, text] of Object.entries(values)) {
        const number = parseLimit(text);

        if (number !== null && number !== defaults[name]) {
            changed[name] = number;
        }
    }

    return changed;
}

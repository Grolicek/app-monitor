export type LimitSlot = 'warning' | 'critical' | 'within' | 'lasting' | 'value';
type Direction = 'higher' | 'lower';

export interface LimitField {
    name: string;
    slot: LimitSlot;
}

export interface LimitRule {
    key: string;
    fields: LimitField[];
    criticalIs?: Direction;
}

export interface LimitGroup {
    key: string;
    rules: LimitRule[];
}

function pair(key: string, warning: string, critical: string, criticalIs?: Direction): LimitRule {
    return {
        key,
        criticalIs,
        fields: [
            { name: warning, slot: 'warning' },
            { name: critical, slot: 'critical' },
        ],
    };
}

function single(key: string, name: string, slot: LimitSlot): LimitRule {
    return { key, fields: [{ name, slot }] };
}

export const LIMIT_GROUPS: LimitGroup[] = [
    {
        key: 'services',
        rules: [
            single('silence', 'silence_minutes', 'critical'),
            pair('health', 'health_warning_minutes', 'health_critical_minutes'),
        ],
    },
    {
        key: 'jobs',
        rules: [
            pair('queue', 'queue_warning_seconds', 'queue_critical_seconds', 'higher'),
            single('failedJobs', 'job_failures_critical_per_hour', 'critical'),
            single('lateTask', 'task_late_minutes', 'warning'),
            single('failedTask', 'task_critical_failures', 'critical'),
        ],
    },
    {
        key: 'requests',
        rules: [
            pair('errorShare', 'server_error_warning_percent', 'server_error_critical_percent', 'higher'),
            pair('errorCount', 'server_error_warning_count', 'server_error_critical_count', 'higher'),
            {
                key: 'slowRoute',
                fields: [
                    { name: 'slow_route_milliseconds', slot: 'warning' },
                    { name: 'slow_route_minutes', slot: 'lasting' },
                ],
            },
        ],
    },
    {
        key: 'exceptions',
        rules: [
            {
                key: 'exception',
                fields: [
                    { name: 'exception_critical_minutes', slot: 'within' },
                    { name: 'exception_critical_count', slot: 'critical' },
                ],
            },
        ],
    },
    {
        key: 'certificates',
        rules: [pair('certificate', 'certificate_warning_days', 'certificate_critical_days', 'lower')],
    },
];

const UNITS = ['minutes', 'seconds', 'milliseconds', 'percent', 'days'];
const COUNTED: Record<string, string> = {
    job_failures_critical_per_hour: 'failures',
    task_critical_failures: 'runs',
    server_error_warning_count: 'errors',
    server_error_critical_count: 'errors',
    exception_critical_count: 'times',
};

export function unitOf(name: string): string | null {
    const last = name.split('_').at(-1) ?? '';

    return UNITS.includes(last) ? last : (COUNTED[name] ?? null);
}

export function groupLimits(defaults: Record<string, number>): LimitGroup[] {
    const known = new Set(LIMIT_GROUPS.flatMap(namesOf));
    const groups = LIMIT_GROUPS.map((group) => ({
        ...group,
        rules: group.rules
            .map((rule) => ({ ...rule, fields: rule.fields.filter((field) => field.name in defaults) }))
            .filter((rule) => rule.fields.length > 0),
    }));
    const others = Object.keys(defaults).filter((name) => !known.has(name));

    return [...groups, { key: 'others', rules: others.map((name) => single(name, name, 'value')) }].filter(
        (group) => group.rules.length > 0,
    );
}

export function namesOf(group: LimitGroup): string[] {
    return group.rules.flatMap((rule) => rule.fields.map((field) => field.name));
}

export function parseLimit(value: string): number | null {
    const text = value.trim().replace(',', '.');
    const number = Number(text);

    return text === '' || !Number.isFinite(number) || number < 0 ? null : number;
}

export function isOutOfOrder(rule: LimitRule, values: Record<string, string>): boolean {
    const [warning, critical] = rule.fields.map((field) => parseLimit(values[field.name] ?? ''));

    if (rule.criticalIs === undefined || typeof warning !== 'number' || typeof critical !== 'number') {
        return false;
    }

    return rule.criticalIs === 'higher' ? critical < warning : critical > warning;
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

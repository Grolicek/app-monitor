import { describe, expect, it } from 'vitest';
import type { ModuleForm, Overview, ProblemActivity, ProblemSummary } from '@/api/types';
import { describeActivity } from '@/lib/activity';
import { changeFilter, countNarrowing, readFilters } from '@/lib/filters';
import { createFormat } from '@/lib/format';
import { changedLimits, groupLimits, isOutOfOrder, parseLimit, unitOf } from '@/lib/limits';
import { configOf, draftOf, hasWrongAddress, isMissing } from '@/lib/modules';
import { localPath } from '@/lib/navigation';
import { payloadFacts, readTrace } from '@/lib/payload';
import { matches } from '@/lib/search';
import { sortBySeverity } from '@/lib/services';
import { judge, waitingCounts } from '@/lib/verdict';

function problem(id: number, severity: 'warning' | 'critical', state: 'open' | 'acknowledged'): ProblemSummary {
    return { id, severity, state } as ProblemSummary;
}

function overview(problems: ProblemSummary[], environments = 2): Overview {
    return { problems, counts: { environments } } as Overview;
}

describe('judge', () => {
    it('is calm without problems and says so when nothing is connected', () => {
        expect(judge(overview([])).tone).toBe('healthy');
        expect(judge(overview([], 0)).tone).toBe('empty');
    });

    it('starts with a critical problem that nobody handles', () => {
        const verdict = judge(
            overview([
                problem(1, 'critical', 'acknowledged'),
                problem(2, 'warning', 'open'),
                problem(3, 'critical', 'open'),
            ]),
        );

        expect(verdict.tone).toBe('critical');
        expect(verdict.first?.id).toBe(3);
        expect(verdict.rest.map((entry) => entry.id)).toEqual([1, 2]);
    });

    it('stays quiet when every problem has somebody', () => {
        expect(judge(overview([problem(1, 'critical', 'acknowledged')])).tone).toBe('handled');
    });
});

describe('waitingCounts', () => {
    it('counts only problems that nobody took or muted', () => {
        const data = {
            problems: [problem(1, 'critical', 'acknowledged'), problem(2, 'critical', 'open')],
            counts: { critical: 14, warning: 0 },
        } as Overview;

        expect(waitingCounts(data)).toEqual({ critical: 13, warning: 0 });
    });
});

describe('filters', () => {
    it('reads known names only and drops empty values', () => {
        expect(readFilters({ severity: 'critical', search: '', other: 'x', kind: ['a', 'b'] })).toEqual({
            severity: 'critical',
        });
    });

    it('changes one filter and keeps the others', () => {
        expect(changeFilter({ state: 'all', kind: 'check' }, 'kind', '')).toEqual({ state: 'all' });
        expect(countNarrowing({ state: 'all', owner: 'me' })).toBe(1);
    });
});

describe('format', () => {
    const format = createFormat('en-GB');
    const now = new Date('2026-05-04T12:00:00Z');

    it('chooses a readable unit for a duration', () => {
        expect([0.4, 214, 1840, 94_000, 7_200_000].map(format.duration)).toEqual([
            '0.4\u00a0ms',
            '214\u00a0ms',
            '1.8\u00a0s',
            '1.6\u00a0min',
            '2\u00a0h',
        ]);
    });

    it('speaks about the past and the future', () => {
        expect(format.ago('2026-05-04T11:53:00Z', now)).toBe('7\u00a0min\u00a0ago');
        expect(format.ago('2026-05-04T14:00:00Z', now)).toContain('in\u00a02');
        expect(createFormat('sk-SK').ago('2026-05-04T11:53:00Z', now)).toContain('pred');
    });

    it('writes percentages from whole numbers', () => {
        expect(format.percent(3.4)).toBe('3.4%');
    });
});

describe('limits', () => {
    const defaults = { queue_warning_seconds: 300, silence_minutes: 3, new_limit: 1 };

    it('sends only values that differ from the default', () => {
        expect(changedLimits({ queue_warning_seconds: '300', silence_minutes: '7,5' }, defaults)).toEqual({
            silence_minutes: 7.5,
        });
    });

    it('shows limits it does not know in a group of their own', () => {
        expect(groupLimits(defaults).at(-1)).toEqual({
            key: 'others',
            rules: [{ key: 'new_limit', fields: [{ name: 'new_limit', slot: 'value' }] }],
        });
        expect(unitOf('slow_route_milliseconds')).toBe('milliseconds');
        expect(unitOf('new_limit')).toBeNull();
    });

    it('knows when a critical limit comes before its warning', () => {
        const rules = groupLimits({
            queue_warning_seconds: 1,
            queue_critical_seconds: 1,
            certificate_warning_days: 1,
            certificate_critical_days: 1,
        }).flatMap((group) => group.rules);
        const isWrong = (key: string, values: Record<string, string>) =>
            rules.filter((rule) => rule.key === key).some((rule) => isOutOfOrder(rule, values));

        expect(isWrong('queue', { queue_warning_seconds: '300', queue_critical_seconds: '60' })).toBe(true);
        expect(isWrong('queue', { queue_warning_seconds: '300', queue_critical_seconds: '900' })).toBe(false);
        expect(isWrong('certificate', { certificate_warning_days: '7', certificate_critical_days: '21' })).toBe(true);
    });

    it('refuses anything but a number from zero', () => {
        expect(['', 'abc', '-1'].map(parseLimit)).toEqual([null, null, null]);
    });
});

describe('module forms', () => {
    const module: ModuleForm = {
        key: 'example',
        fields: [
            { name: 'addresses', type: 'email_list', required: true },
            { name: 'secret', type: 'secret', required: true },
            { name: 'port', type: 'number', required: false, default: 443 },
        ],
    };

    it('starts with defaults and turns text into values', () => {
        const draft = draftOf(module, null);
        expect(draft).toEqual({ addresses: '', secret: '', port: '443' });

        expect(configOf(module, { ...draft, addresses: 'a@example.com, b@example.com' })).toEqual({
            addresses: ['a@example.com', 'b@example.com'],
            secret: null,
            port: 443,
        });
    });

    it('asks for a secret only when none is stored', () => {
        const secret = module.fields[1];

        if (secret === undefined) {
            throw new Error('The field is missing');
        }

        expect(isMissing(secret, { secret: '' }, true)).toBe(true);
        expect(isMissing(secret, { secret: '' }, false)).toBe(false);
    });
});

describe('hasWrongAddress', () => {
    const field = { name: 'to', type: 'email_list', required: true } as const;

    it('finds one bad address among good ones', () => {
        expect(hasWrongAddress(field, { to: 'a@example.com\nb' })).toBe(true);
        expect(hasWrongAddress(field, { to: 'a@example.com\nb@example.com' })).toBe(false);
    });
});

describe('activity', () => {
    const entry = (type: string, data: Record<string, unknown>, name?: string): ProblemActivity => ({
        id: 1,
        type,
        data,
        user: name === undefined ? null : { id: 1, name },
        createdAt: '',
    });

    it('tells a person from the system', () => {
        expect(describeActivity(entry('resolved', { cause: 'cleared' })).key).toBe('resolved');
        expect(describeActivity(entry('resolved', { cause: 'person' }, 'Eva'))).toEqual({
            key: 'resolvedBy',
            values: { by: 'Eva' },
        });
    });

    it('explains observe mode and keeps unknown types readable', () => {
        expect(describeActivity(entry('notified', { observed: true, channels: ['Mail'] })).key).toBe(
            'observedChannels',
        );
        expect(describeActivity(entry('moved', {})).values.type).toBe('moved');
    });
});

describe('payload', () => {
    it('finds a trace and leaves it out of the facts', () => {
        const payload = { trace: [{ file: 'a.php:1' }, 'noise'], queue: 'mail', empty: null };

        expect(readTrace(payload)).toEqual([{ file: 'a.php:1', source: '', code: null, isApplication: false }]);
        expect(payloadFacts(payload)).toEqual([{ label: 'Queue', value: 'mail' }]);
    });
});

describe('small helpers', () => {
    it('never leaves the site after signing in', () => {
        expect(localPath('/acme/problems?kind=check')).toBe('/acme/problems?kind=check');
        expect(['https://evil.example', '//evil.example', '/\\evil.example', undefined].map(localPath)).toEqual([
            '/',
            '/',
            '/',
            '/',
        ]);
    });

    it('searches without accents and in any word order', () => {
        expect(matches('Účtovníctvo production', 'prod uct')).toBe(true);
        expect(matches('Shop', 'bill')).toBe(false);
    });

    it('puts the worst service first', () => {
        expect(
            sortBySeverity([
                { status: 'ok', name: 'a' },
                { status: 'silent', name: 'b' },
                { status: 'critical', name: 'c' },
            ]).map((entry) => entry.name),
        ).toEqual(['c', 'b', 'a']);
    });
});

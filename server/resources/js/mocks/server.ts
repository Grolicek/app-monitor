import type { HealthFinding, ProblemState, ProblemSummary } from '@/api/types';
import { isLocale, preferredLocale } from '@/i18n';
import * as fixtures from './fixtures';
import * as system from './system';

export type MockScenario =
    | 'failing'
    | 'pending'
    | 'nomail'
    | 'unhealthy'
    | 'broken'
    | 'warning'
    | 'calm'
    | 'handled'
    | 'empty'
    | 'guest'
    | 'setup';

function json(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

const done = (): Response => new Response(null, { status: 204 });
const record = (value: unknown): Response =>
    value === null || value === undefined ? json({ message: '' }, 404) : json({ data: value });
const list = (data: unknown[], meta: object = {}): Response => json({ data, meta: { nextCursor: null, ...meta } });
const TOKEN = 'mon_7f3QyVtK2nWcR8xLbE5sJ9hDpAzUgT4mXqN6';

function sessionFor(scenario: MockScenario): Response {
    const locale = preferredLocale();
    const { user } = fixtures.session;
    const isGuest = scenario === 'guest' || scenario === 'setup';

    return json({
        ...fixtures.session,
        user:
            isGuest || user === null
                ? null
                : {
                      ...user,
                      locale: isLocale(locale) ? locale : 'en',
                      pendingEmail: scenario === 'pending' ? 'jana@example.com' : null,
                  },
        mailEnabled: scenario !== 'nomail',
        workspaces: isGuest ? [] : fixtures.session.workspaces,
        setupRequired: scenario === 'setup',
    });
}

function matching(url: URL): ProblemSummary[] {
    const read = (name: string): string => url.searchParams.get(name) ?? '';
    const state = read('state') || 'unresolved';
    const all = [...fixtures.problems, ...fixtures.settled];

    return all.filter((problem) => {
        const inState =
            state === 'all' ||
            problem.state === state ||
            (state === 'unresolved' && ['open', 'acknowledged'].includes(problem.state));
        const inFilters = [
            [read('severity'), problem.severity],
            [read('kind'), problem.kind],
            [read('project'), problem.place.projectSlug],
        ].every(([wanted, value]) => wanted === '' || wanted === value);
        const isOwned = read('owner') === '' || problem.owner?.id === 1;

        return inState && inFilters && isOwned && problem.title.toLowerCase().includes(read('search').toLowerCase());
    });
}

const RESULTS: Record<string, ProblemState> = {
    acknowledge: 'acknowledged',
    mute: 'muted',
    unmute: 'open',
    resolve: 'resolved',
    reopen: 'open',
};

function act(id: number, action: string): Response {
    const state = RESULTS[action];
    const stored = [...fixtures.problems, ...fixtures.settled].find((problem) => problem.id === id);

    if (stored !== undefined && state !== undefined) {
        stored.state = state;
    }

    return record(fixtures.detail(id));
}

function healthFindings(scenario: MockScenario): HealthFinding[] {
    if (scenario === 'empty') {
        return [{ key: 'channel', since: null }];
    }

    return scenario === 'unhealthy'
        ? [
              { key: 'scheduler', since: fixtures.ago(26 * 60_000) },
              { key: 'queue', since: fixtures.ago(41 * 60_000) },
              { key: 'debug', since: null },
              { key: 'channel', since: null },
          ]
        : [];
}

function readWorkspace(scenario: MockScenario, path: string, url: URL): Response {
    const id = Number(/\/(\d+)/.exec(path)?.[1]);

    switch (path.replace(/\/\d+/g, '/#').replace(/^\/projects\/[^/]+/, '/projects/@')) {
        case '/overview':
            return record(
                fixtures.overview(
                    ['failing', 'guest', 'setup', 'unhealthy'].includes(scenario) ? 'broken' : (scenario as 'calm'),
                ),
            );
        case '/health':
            return record({ findings: healthFindings(scenario) });
        case '/problems': {
            const items = ['broken', 'warning', 'unhealthy'].includes(scenario) ? matching(url) : [];

            return list(items, { counts: { unresolved: 6, critical: 3, warning: 3, mine: 1 } });
        }
        case '/problems/#':
            return record(fixtures.detail(id));
        case '/problems/#/events':
            return list(id === 101 ? [fixtures.events[0]] : []);
        case '/projects':
            return list(scenario === 'empty' ? [] : fixtures.projects);
        case '/projects/@':
            return record(fixtures.projects.find((project) => path.endsWith(project.slug)));
        case '/projects/@/issue-connection':
            return json({ data: scenario === 'empty' ? null : fixtures.issueConnection });
        case '/environments/#':
            return record(fixtures.environment(id));
        case '/environments/#/metrics':
            return record(fixtures.metrics(url.searchParams.get('range') ?? '24h'));
        case '/environments/#/groups':
            return list(url.searchParams.get('type') === 'request' ? fixtures.routes : fixtures.jobs);
        case '/environments/#/queues':
            return list(fixtures.queues);
        case '/environments/#/tasks':
            return list(fixtures.tasks);
        case '/environments/#/events':
            return list(fixtures.events);
        case '/environments/#/checks':
            return list(fixtures.checks);
        case '/events/#':
            return record(fixtures.eventDetail(id));
        case '/channels':
            return list(fixtures.channels);
        case '/exports':
            return list(fixtures.exportList);
        case '/notifications/mine':
            return record({
                ...fixtures.members[0]?.notifications,
                email: 'demo@example.com',
                isMailReady: scenario !== 'nomail',
            });
        case '/members':
            return list(fixtures.members);
        case '/members/#': {
            const member = fixtures.members.find((entry) => entry.id === id);

            return record(member === undefined ? null : system.memberDetail(member));
        }
        case '/audit':
            return list(system.audit);
        case '/directory/people':
            return list(system.directoryPeople);
        case '/settings':
            return record({ name: 'Acme', locale: 'en', timezone: 'Europe/Bratislava', digestTime: '08:00' });
        case '/modules':
            return json(fixtures.modules);
        default:
            return json({ message: '' }, 404);
    }
}

function writeWorkspace(scenario: MockScenario, path: string, method: string): Response {
    const action = /^\/problems\/(\d+)\/(\w+)$/.exec(path);

    if (action !== null) {
        return act(Number(action[1]), action[2] ?? '');
    }

    if (path.endsWith('/token')) {
        return json({ data: { token: TOKEN } });
    }

    if (path.endsWith('/environments')) {
        return record({ ...fixtures.environment(2), token: TOKEN });
    }

    if (method === 'POST' && path === '/channels') {
        return record(fixtures.channels[0]);
    }

    if (method === 'POST' && path.endsWith('/checks')) {
        return record(fixtures.checks[0]);
    }

    if (path === '/exports') {
        return record({ ...fixtures.exportList[0], token: TOKEN });
    }

    if (path === '/members') {
        return record({
            ...fixtures.members[2],
            inviteUrl: scenario === 'nomail' ? `${window.location.origin}/invitations/3?expires=1&signature=abc` : null,
            isMailed: scenario !== 'nomail',
        });
    }

    const member = fixtures.members.find((entry) => entry.id === Number(/^\/members\/(\d+)/.exec(path)?.[1]));

    if (member !== undefined && path.endsWith('/account')) {
        return record({ ...system.memberDetail(member), resetUrl: null });
    }

    if (path.endsWith('/account/password-link')) {
        return record({ isMailed: false, url: `${window.location.origin}/reset-password/abc` });
    }

    if (method === 'POST' && path === '/projects') {
        return record(fixtures.projects[0]);
    }

    return method === 'DELETE' || path.endsWith('/test') ? done() : json({ data: {} });
}

function answerSystem(scenario: MockScenario, path: string, method: string): Response {
    const section = /^\/settings\/(\w+)$/.exec(path)?.[1];

    if (section !== undefined) {
        return record(system.systemSection(section));
    }

    if (path.endsWith('/test')) {
        return record({
            isOk: true,
            message: 'The connection works.',
            details: [{ label: 'Server', value: 'dc1.example.com' }],
        });
    }

    if (path === '/updates/install') {
        system.startUpdate();
    }

    if (path.startsWith('/updates')) {
        return record(system.updatesFor(scenario));
    }

    switch (path) {
        case '/status':
            return record(system.systemStatus);
        case '/workspaces':
            return method === 'GET' ? list(system.systemWorkspaces) : record(system.systemWorkspaces[1]);
        case '/audit':
            return list(system.audit);
        default:
            return done();
    }
}

export function answer(scenario: MockScenario, url: URL, init: RequestInit): Response {
    const method = init.method ?? 'GET';
    const inside = /^\/api\/v1\/workspaces\/[^/]+(\/.*)$/.exec(url.pathname)?.[1];

    if (scenario === 'failing' && inside !== undefined && method === 'GET' && inside !== '/overview') {
        return json({ message: '' }, 500);
    }

    if (inside !== undefined) {
        return method === 'GET' ? readWorkspace(scenario, inside, url) : writeWorkspace(scenario, inside, method);
    }

    if (url.pathname.startsWith('/api/v1/system')) {
        return answerSystem(scenario, url.pathname.replace('/api/v1/system', ''), method);
    }

    if (url.pathname === '/api/v1/account/sessions' && method === 'GET') {
        return list(system.sessions);
    }

    if (url.pathname === '/api/v1/session') {
        return sessionFor(scenario);
    }

    if (url.pathname === '/api/v1/live') {
        return json({ data: { url: '/', renewAfterSeconds: 120 } });
    }

    if (url.pathname.startsWith('/api/v1/invitations/')) {
        return method === 'GET'
            ? record({
                  workspaceName: 'Acme',
                  name: 'Eva Horváthová',
                  email: url.pathname.endsWith('/4') ? 'demo@example.com' : 'eva@example.com',
                  hasAccount: !url.pathname.endsWith('/3'),
                  expiresAt: new Date(Date.now() + 86_400_000).toISOString(),
              })
            : done();
    }

    return url.pathname === '/login' ? json({ two_factor: true }) : done();
}

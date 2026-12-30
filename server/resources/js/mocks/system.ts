import type {
    AccountSession,
    AuditEntry,
    Member,
    MemberDetail,
    SystemSection,
    SystemStatus,
    UpdateRun,
    Updates,
} from '@/api/types';

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const ago = (milliseconds: number): string => new Date(Date.now() - milliseconds).toISOString();

export const sessions: AccountSession[] = [
    {
        id: 's1',
        ip: '192.0.2.10',
        browser: 'Edge',
        system: 'Windows',
        lastActiveAt: ago(20_000),
        isCurrent: true,
    },
    {
        id: 's2',
        ip: '192.0.2.44',
        browser: 'Safari',
        system: 'iPhone',
        lastActiveAt: ago(5 * HOUR),
        isCurrent: false,
    },
];

export function memberDetail(member: Member): MemberDetail {
    const isSelf = member.id === 1;

    return {
        ...member,
        account: {
            username: member.source === 'directory' ? 'peter.novak' : null,
            locale: 'sk',
            isEmailConfirmed: member.isPending !== true,
            createdAt: ago(200 * DAY),
            directorySyncedAt: member.source === 'directory' ? ago(24 * MINUTE) : null,
            isSsoLinked: member.source === 'sso',
            workspaces: ['Acme'],
        },
        sessions:
            member.lastSeenAt === null
                ? []
                : sessions.map((entry) => ({ ...entry, isCurrent: isSelf && entry.isCurrent })),
        can: { manageAccount: true, changeSource: !isSelf, setAdministrator: !isSelf, remove: !isSelf },
        isLastLocalAdministrator: isSelf,
        sources: ['local', 'directory', 'sso'],
    };
}

const VALUES: Record<string, SystemSection['values']> = {
    general: { name: 'Monitor', url: 'https://monitor.example.com', locale: 'en', timezone: 'Europe/Bratislava' },
    security: {
        allowsPasswordSignIn: true,
        requiresTwoFactor: 'owners',
        sessionMinutes: 120,
        allowsPrivateNetworks: true,
    },
    directory: {
        isEnabled: true,
        label: 'Acme',
        passwordUrl: 'https://password.example.com',
        hosts: ['dc1.example.com', 'dc2.example.com'],
        port: 636,
        encryption: 'ldaps',
        verifiesCertificate: true,
        caCertificate: null,
        baseDn: 'OU=People,DC=example,DC=com',
        bindUsername: 'CN=reader,DC=example,DC=com',
        bindPassword: null,
        userFilter: null,
        usernameAttribute: 'sAMAccountName',
        nameAttribute: 'displayName',
        emailAttribute: 'mail',
        idAttribute: 'objectGUID',
        createsAccounts: true,
        workspaceId: 1,
        groupRoles: [{ group: 'CN=Developers,OU=Groups,DC=example,DC=com', role: 'member' }],
        defaultRole: 'viewer',
        syncsHourly: true,
    },
    sso: {
        isEnabled: false,
        label: null,
        passwordUrl: null,
        issuer: null,
        clientId: null,
        clientSecret: null,
        scopes: null,
    },
    mail: {
        driver: 'graph',
        fromAddress: 'monitor@example.com',
        fromName: 'Monitor',
        host: null,
        port: 587,
        encryption: 'starttls',
        username: null,
        password: null,
        tenant: '00000000-0000-0000-0000-000000000000',
        clientId: '11111111-1111-1111-1111-111111111111',
        authentication: 'secret',
        clientSecret: null,
        certificate: null,
        certificateKey: null,
        certificatePassphrase: null,
        mailbox: 'monitor@example.com',
        savesToSentItems: false,
    },
    alerting: {
        escalateAfterMinutes: 30,
        reminderHours: 24,
        quietMinutesAfterRelease: 5,
        resolveAfterDays: 14,
        watchdogUrl: null,
        healthToken: null,
    },
    updates: { isAutomatic: true, startsAt: '03:00', windowHours: 2, days: [2, 4], keepsBackups: 5 },
    data: { eventDays: 14, metricDays: 395, queueSampleDays: 14, maximumMegabytes: 25, requestsPerMinute: 600 },
};

export function systemSection(section: string): SystemSection {
    return {
        section,
        values: VALUES[section] ?? {},
        secrets: { clientSecret: section === 'mail', bindPassword: section === 'directory' },
        origins: {},
        updatedAt: ago(3 * DAY),
        updatedBy: { id: 1, name: 'Jana Demo' },
    };
}

export const systemStatus: SystemStatus = {
    version: '1.4.0',
    startedChecks: [
        { key: 'database', status: 'ok', value: '2 ms', at: null },
        { key: 'scheduler', status: 'ok', value: null, at: ago(30_000) },
        { key: 'queue', status: 'ok', value: '4 s', at: ago(4_000) },
        { key: 'failedJobs', status: 'warning', value: '2', at: ago(4 * HOUR) },
        { key: 'live', status: 'ok', value: null, at: null },
        { key: 'mail', status: 'ok', value: 'Microsoft 365', at: ago(2 * HOUR) },
        { key: 'directory', status: 'ok', value: 'dc1.example.com', at: ago(24 * MINUTE) },
        { key: 'storage', status: 'unknown', value: null, at: null },
    ],
    facts: [
        { key: 'phpVersion', value: '8.5.1' },
        { key: 'databaseVersion', value: '18.1' },
        { key: 'databaseBytes', value: 4_812_000_000 },
        { key: 'events', value: 5_204_118 },
        { key: 'users', value: 7 },
        { key: 'workspaces', value: 2 },
    ],
};

export const systemWorkspaces = [
    { id: 1, slug: 'acme', name: 'Acme', users: 7, projects: 4, role: 'owner' as const, createdAt: ago(200 * DAY) },
    { id: 2, slug: 'side-project', name: 'Side project', users: 2, projects: 1, role: null, createdAt: ago(60 * DAY) },
];

export const audit: AuditEntry[] = [
    {
        id: 4,
        action: 'member.changed',
        actor: { id: 1, name: 'Jana Demo' },
        subject: { type: 'user', id: 2, name: 'Peter Novák' },
        changes: [
            { field: 'role', before: 'viewer', after: 'member' },
            { field: 'projects', before: ['Shop'], after: ['Shop', 'Billing'] },
        ],
        ip: '192.0.2.10',
        createdAt: ago(18 * MINUTE),
    },
    {
        id: 3,
        action: 'settings.updated',
        actor: { id: 1, name: 'Jana Demo' },
        subject: { type: 'settings', id: null, name: 'mail' },
        changes: [
            { field: 'driver', before: 'smtp', after: 'graph' },
            { field: 'clientSecret', before: null, after: null },
        ],
        ip: '192.0.2.10',
        createdAt: ago(3 * DAY),
    },
    {
        id: 2,
        action: 'member.blocked',
        actor: null,
        subject: { type: 'user', id: 6, name: 'Tomáš Urban' },
        changes: [],
        ip: null,
        createdAt: ago(3 * DAY + HOUR),
    },
];

export const directoryPeople = [
    { username: 'eva.kralova', name: 'Eva Kráľová', email: 'eva.kralova@example.com', isMember: false },
    { username: 'peter.novak', name: 'Peter Novák', email: 'peter@example.com', isMember: true },
];

const pastRun: UpdateRun = {
    id: 2,
    from: '1.3.2',
    to: '1.4.0',
    status: 'succeeded',
    step: 'verify',
    trigger: 'person',
    requestedBy: { id: 1, name: 'Jana Demo' },
    message: null,
    backup: { name: 'monitor-1.3.2.dump', bytes: 84_200_000 },
    startedAt: ago(6 * DAY),
    finishedAt: ago(6 * DAY),
};
let running: UpdateRun | null = null;
let startedAt = 0;
const MOCK_STEP_MS = 3000;

export function updatesFor(scenario: string): Updates {
    const steps = ['download', 'backup', 'prepare', 'switch', 'verify'] as const;
    const step = running === null ? undefined : steps[Math.floor((Date.now() - startedAt) / MOCK_STEP_MS)];
    const run = running === null || step === undefined ? null : { ...running, step };
    const isMissing = scenario === 'nomail';

    return {
        version: '1.4.0',
        isReleased: true,
        updater: isMissing
            ? {
                  isConnected: false,
                  seenAt: null,
                  engine: null,
                  version: null,
                  command: 'monitor-setup change --updater on',
              }
            : { isConnected: true, seenAt: ago(12_000), engine: 'quadlet', version: '1.4.0', command: null },
        available: isMissing
            ? null
            : {
                  version: '1.5.0',
                  notes: '## New\n- People sign in with the directory\n- Updates with one press\n\n## Fixed\n- Folding no longer jumps',
                  publishedAt: ago(DAY),
              },
        checkedAt: isMissing ? null : ago(40 * MINUTE),
        checkError: null,
        isChecking: false,
        nextWindowAt: isMissing ? null : new Date(Date.now() + 13 * HOUR).toISOString(),
        run,
        runs: [
            pastRun,
            {
                ...pastRun,
                id: 1,
                from: '1.3.1',
                to: '1.3.2',
                status: 'returned',
                trigger: 'automatic',
                requestedBy: null,
                message: 'The new version did not become healthy within 90 seconds.',
                finishedAt: ago(20 * DAY),
            },
        ],
    };
}

export function startUpdate(): void {
    startedAt = Date.now();
    running = { ...pastRun, id: 3, from: '1.4.0', to: '1.5.0', status: 'running', finishedAt: null, backup: null };
}

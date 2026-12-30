import type { SetupReport, SetupStepState, SetupSuggestions, SystemSection, Updates } from '@/api/types';

const ARRIVAL_MS = 9000;
const BLANK: Record<string, SystemSection['values']> = {
    general: { name: 'Monitor', url: 'http://localhost', locale: 'en', timezone: 'UTC' },
    mail: { driver: 'none', port: 587, encryption: 'starttls', authentication: 'secret', savesToSentItems: false },
    directory: {
        isEnabled: false,
        label: 'Active Directory',
        port: 636,
        encryption: 'ldaps',
        verifiesCertificate: true,
        userFilter: '(&(objectCategory=person)(objectClass=user))',
        usernameAttribute: 'sAMAccountName',
        nameAttribute: 'displayName',
        emailAttribute: 'mail',
        idAttribute: 'objectGUID',
        createsAccounts: false,
        syncsHourly: true,
    },
    sso: { isEnabled: false, label: 'OpenID Connect', scopes: 'openid email profile' },
    updates: { isAutomatic: false, startsAt: '03:00', windowHours: 2, days: [], keepsBackups: 5 },
};
const SUGGESTIONS: SetupSuggestions = {
    general: {
        url: { value: window.location.origin, from: 'request' },
        locale: { value: 'sk', from: 'browser' },
        timezone: { value: 'Europe/Bratislava', from: 'browser' },
    },
    directory: {
        hosts: { value: ['dc1.corp.example.com', 'dc2.corp.example.com'], from: 'dns' },
        baseDn: { value: 'DC=corp,DC=example,DC=com', from: 'directory' },
        workspaceId: { value: 1, from: 'setup' },
    },
    sso: {
        label: { value: 'Microsoft', from: 'dns' },
        issuer: { value: 'https://login.microsoftonline.com/11111111-2222-3333-4444-555555555555/v2.0', from: 'dns' },
    },
    mail: {
        driver: { value: 'graph', from: 'dns' },
        tenant: { value: '11111111-2222-3333-4444-555555555555', from: 'dns' },
        fromAddress: { value: 'demo@example.com', from: 'address' },
        mailbox: { value: 'demo@example.com', from: 'address' },
        username: { value: 'demo@example.com', from: 'address' },
    },
};
const MESSAGES: Record<string, string> = {
    administrator: 'Can always enter with a password of this server: Jana Demo',
    general: 'You have this address open right now, so it works.',
    'sign-in': 'The directory answers and shows its people.',
    mail: 'The mail server accepts this server.',
    updates: 'The updater reports. A person starts each update.',
    application: 'Shop sends its records.',
};
const states: Record<string, SetupStepState> = {
    administrator: 'done',
    general: 'open',
    'sign-in': 'open',
    mail: 'open',
    updates: 'open',
    application: 'open',
};
const saved = new Map<string, SystemSection['values']>();
let knowsCode = false;
let hasPerson = false;
let askedForUpdaterAt: number | null = null;

/** A server right after its installation. It keeps what a person does until the page is loaded again. */
export const freshServer = {
    get hasPerson(): boolean {
        return hasPerson;
    },
    gate: () => ({
        isRequired: true,
        needsCode: !knowsCode,
        isCodeReady: true,
        command: 'monitor-setup link',
    }),
    accept(code: string): boolean {
        knowsCode = code.length >= 32;

        return knowsCode;
    },
    createPerson(): void {
        hasPerson = true;
    },
    report: (): SetupReport => ({
        steps: Object.entries(states).map(([key, state]) => ({
            key,
            state,
            isRequired: key === 'administrator' || key === 'general',
        })),
        finishedAt: null,
    }),
    change(step: string, state: SetupStepState): void {
        states[step] = state;
    },
    check: (step: string) => ({ key: step, status: 'ok' as const, message: MESSAGES[step] ?? '' }),
    suggestions: (): SetupSuggestions => SUGGESTIONS,
    save(section: string, values: SystemSection['values']): void {
        saved.set(section, values);
        states[section === 'directory' || section === 'sso' ? 'sign-in' : section] = 'done';
    },
    section(section: string): SystemSection {
        const own = saved.get(section);

        return {
            section,
            values: own ?? BLANK[section] ?? {},
            secrets: {},
            origins: {},
            updatedAt: own === undefined ? null : new Date().toISOString(),
            updatedBy: own === undefined ? null : { id: 1, name: 'Jana Demo' },
        };
    },
    updates(connected: Updates): Updates {
        askedForUpdaterAt ??= Date.now();

        return Date.now() - askedForUpdaterAt > ARRIVAL_MS
            ? { ...connected, available: null, runs: [] }
            : {
                  ...connected,
                  available: null,
                  checkedAt: null,
                  runs: [],
                  updater: {
                      isConnected: false,
                      seenAt: null,
                      engine: null,
                      version: null,
                      command: 'monitor-setup change --updater on',
                  },
              };
    },
};

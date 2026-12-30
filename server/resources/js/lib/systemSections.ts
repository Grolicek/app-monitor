import type { Role, SystemValue } from '@/api/types';

export const SYSTEM_SECTIONS = [
    'general',
    'security',
    'directory',
    'sso',
    'mail',
    'alerting',
    'data',
    'updates',
] as const;
export type SystemSectionKey = (typeof SYSTEM_SECTIONS)[number];

export interface GroupRole {
    group: string;
    role: Role;
}

export type SystemDraft = Record<string, string | boolean | GroupRole[] | number[]>;

export interface SystemField {
    name: string;
    type:
        | 'text'
        | 'url'
        | 'email'
        | 'number'
        | 'secret'
        | 'boolean'
        | 'select'
        | 'cards'
        | 'list'
        | 'lines'
        | 'zone'
        | 'language'
        | 'time'
        | 'days'
        | 'roles'
        | 'workspace';
    options?: string[];
    width?: 'code' | 'short' | 'medium' | 'long';
    unit?: 'backups' | 'minutes' | 'hours' | 'days' | 'megabytes' | 'perMinute';
    isOptional?: boolean;
    when?: (draft: SystemDraft) => boolean;
}

export interface SystemFieldGroup {
    key: string;
    fields: SystemField[];
    when?: (draft: SystemDraft) => boolean;
}

export interface SystemSectionForm {
    groups: SystemFieldGroup[];
    /**
     * What the test of unsaved values asks for. Without it the section has no test. A field that is tried before saving
     * asks for a second press when it fails.
     */
    test?: { input: 'to' | 'username' | null; when: (draft: SystemDraft) => boolean; triesBeforeSaving?: string };
}

const isAutomatic = (draft: SystemDraft): boolean => draft.isAutomatic === true;
const isOn = (draft: SystemDraft): boolean => draft.isEnabled === true;
const uses = (driver: string) => (draft: SystemDraft) => draft.driver === driver;
const signsBy = (way: string) => (draft: SystemDraft) => draft.authentication === way;
const count = (name: string, unit: SystemField['unit']): SystemField => ({ name, type: 'number', width: 'code', unit });

export const SYSTEM_FORMS: Record<SystemSectionKey, SystemSectionForm> = {
    general: {
        groups: [
            {
                key: 'identity',
                fields: [
                    { name: 'name', type: 'text' },
                    { name: 'url', type: 'url', width: 'long' },
                ],
            },
            {
                key: 'defaults',
                fields: [
                    { name: 'locale', type: 'language', width: 'short' },
                    { name: 'timezone', type: 'zone' },
                ],
            },
        ],
        test: { input: null, when: (draft) => draft.url !== '', triesBeforeSaving: 'url' },
    },
    security: {
        groups: [
            { key: 'passwords', fields: [{ name: 'allowsPasswordSignIn', type: 'boolean' }] },
            {
                key: 'protection',
                fields: [
                    {
                        name: 'requiresTwoFactor',
                        type: 'select',
                        options: ['nobody', 'owners', 'everyone'],
                        width: 'short',
                    },
                    count('sessionMinutes', 'minutes'),
                ],
            },
            { key: 'network', fields: [{ name: 'allowsPrivateNetworks', type: 'boolean' }] },
        ],
    },
    directory: {
        groups: [
            {
                key: 'state',
                fields: [
                    { name: 'isEnabled', type: 'boolean' },
                    { name: 'label', type: 'text', when: isOn },
                    { name: 'passwordUrl', type: 'url', width: 'long', isOptional: true, when: isOn },
                ],
            },
            {
                key: 'connection',
                when: isOn,
                fields: [
                    { name: 'hosts', type: 'list' },
                    { name: 'port', type: 'number', width: 'code' },
                    {
                        name: 'encryption',
                        type: 'select',
                        options: ['ldaps', 'starttls', 'none'],
                        width: 'short',
                    },
                    { name: 'verifiesCertificate', type: 'boolean', when: (draft) => draft.encryption !== 'none' },
                    {
                        name: 'caCertificate',
                        type: 'lines',
                        isOptional: true,
                        when: (draft) => draft.encryption !== 'none' && draft.verifiesCertificate === true,
                    },
                    { name: 'bindUsername', type: 'text' },
                    { name: 'bindPassword', type: 'secret' },
                ],
            },
            {
                key: 'people',
                when: isOn,
                fields: [
                    { name: 'baseDn', type: 'text', width: 'long' },
                    { name: 'userFilter', type: 'text', width: 'long', isOptional: true },
                    { name: 'usernameAttribute', type: 'text', width: 'short' },
                    { name: 'nameAttribute', type: 'text', width: 'short' },
                    { name: 'emailAttribute', type: 'text', width: 'short' },
                    { name: 'idAttribute', type: 'text', width: 'short' },
                ],
            },
            {
                key: 'accounts',
                when: isOn,
                fields: [
                    { name: 'createsAccounts', type: 'boolean' },
                    { name: 'workspaceId', type: 'workspace', when: (draft) => draft.createsAccounts === true },
                    { name: 'groupRoles', type: 'roles', when: (draft) => draft.createsAccounts === true },
                    {
                        name: 'defaultRole',
                        type: 'select',
                        options: ['', 'viewer', 'member', 'owner'],
                        when: (draft) => draft.createsAccounts === true,
                    },
                    { name: 'syncsHourly', type: 'boolean' },
                ],
            },
        ],
        test: { input: 'username', when: isOn },
    },
    sso: {
        groups: [
            {
                key: 'state',
                fields: [
                    { name: 'isEnabled', type: 'boolean' },
                    { name: 'label', type: 'text', when: isOn },
                    { name: 'passwordUrl', type: 'url', width: 'long', isOptional: true, when: isOn },
                ],
            },
            {
                key: 'provider',
                when: isOn,
                fields: [
                    { name: 'issuer', type: 'url', width: 'long' },
                    { name: 'clientId', type: 'text' },
                    { name: 'clientSecret', type: 'secret' },
                    { name: 'scopes', type: 'text', isOptional: true },
                ],
            },
        ],
        test: { input: null, when: isOn },
    },
    mail: {
        groups: [
            {
                key: 'way',
                fields: [{ name: 'driver', type: 'cards', options: ['none', 'smtp', 'graph'] }],
            },
            {
                key: 'sender',
                when: (draft) => draft.driver !== 'none',
                fields: [
                    { name: 'fromAddress', type: 'email' },
                    { name: 'fromName', type: 'text', isOptional: true },
                ],
            },
            {
                key: 'smtp',
                when: uses('smtp'),
                fields: [
                    { name: 'host', type: 'text' },
                    { name: 'port', type: 'number', width: 'code' },
                    { name: 'encryption', type: 'select', options: ['starttls', 'tls', 'none'], width: 'short' },
                    { name: 'username', type: 'text', isOptional: true },
                    { name: 'password', type: 'secret', isOptional: true },
                ],
            },
            {
                key: 'graph',
                when: uses('graph'),
                fields: [
                    { name: 'tenant', type: 'text' },
                    { name: 'clientId', type: 'text' },
                    { name: 'mailbox', type: 'email' },
                    {
                        name: 'authentication',
                        type: 'select',
                        options: ['secret', 'certificate'],
                        width: 'short',
                    },
                    { name: 'clientSecret', type: 'secret', when: signsBy('secret') },
                    { name: 'certificate', type: 'lines', when: signsBy('certificate') },
                    { name: 'certificateKey', type: 'lines', when: signsBy('certificate') },
                    { name: 'certificatePassphrase', type: 'secret', isOptional: true, when: signsBy('certificate') },
                    { name: 'savesToSentItems', type: 'boolean' },
                ],
            },
        ],
        test: { input: 'to', when: (draft) => draft.driver !== 'none' },
    },
    alerting: {
        groups: [
            {
                key: 'reminders',
                fields: [count('escalateAfterMinutes', 'minutes'), count('reminderHours', 'hours')],
            },
            {
                key: 'quiet',
                fields: [count('quietMinutesAfterRelease', 'minutes'), count('resolveAfterDays', 'days')],
            },
            {
                key: 'outside',
                fields: [
                    { name: 'watchdogUrl', type: 'url', width: 'long', isOptional: true },
                    { name: 'healthToken', type: 'secret', isOptional: true },
                ],
            },
        ],
    },
    data: {
        groups: [
            {
                key: 'keeping',
                fields: [count('eventDays', 'days'), count('metricDays', 'days'), count('queueSampleDays', 'days')],
            },
            {
                key: 'intake',
                fields: [count('maximumMegabytes', 'megabytes'), count('requestsPerMinute', 'perMinute')],
            },
        ],
    },
    updates: {
        groups: [
            {
                key: 'automatic',
                fields: [
                    { name: 'isAutomatic', type: 'boolean' },
                    { name: 'startsAt', type: 'time', width: 'code', when: isAutomatic },
                    { ...count('windowHours', 'hours'), when: isAutomatic },
                    { name: 'days', type: 'days', when: isAutomatic },
                ],
            },
            { key: 'safety', fields: [count('keepsBackups', 'backups')] },
        ],
    },
};

export function fieldsOf(section: SystemSectionKey): SystemField[] {
    return SYSTEM_FORMS[section].groups.flatMap((group) => group.fields);
}

export function isShown(section: SystemSectionKey, field: string, draft: SystemDraft): boolean {
    const group = SYSTEM_FORMS[section].groups.find((entry) => entry.fields.some(({ name }) => name === field));
    const own = group?.fields.find(({ name }) => name === field);

    return own !== undefined && (group?.when?.(draft) ?? true) && (own.when?.(draft) ?? true);
}

export function draftValue(field: SystemField, value: SystemValue | undefined): SystemDraft[string] {
    switch (field.type) {
        case 'boolean':
            return value === true;
        case 'roles':
            return Array.isArray(value) ? (value as GroupRole[]).map((entry) => ({ ...entry })) : [];
        case 'days':
            return Array.isArray(value) ? value.map(Number) : [];
        case 'list':
            return Array.isArray(value) ? value.join('\n') : '';
        case 'secret':
            return '';
        default:
            return value === null || value === undefined ? '' : String(value);
    }
}

export function systemDraftOf(section: SystemSectionKey, values: Record<string, SystemValue>): SystemDraft {
    return Object.fromEntries(fieldsOf(section).map((field) => [field.name, draftValue(field, values[field.name])]));
}

function savedValue(field: SystemField, draft: SystemDraft[string] | undefined): SystemValue {
    if (typeof draft === 'boolean') {
        return draft;
    }

    if (field.type === 'days') {
        return [...((draft ?? []) as number[])].sort();
    }

    if (Array.isArray(draft)) {
        return (draft as GroupRole[])
            .filter(({ group }) => group.trim() !== '')
            .map(({ group, role }) => ({ group: group.trim(), role }));
    }

    const text = (draft ?? '').trim();

    if (field.type === 'list') {
        return text.split(/[\s,;]+/).filter((entry) => entry !== '');
    }

    if (text === '') {
        return null;
    }

    return field.type === 'number' || field.type === 'workspace' ? Number(text.replace(',', '.')) : text;
}

export function systemValuesOf(section: SystemSectionKey, draft: SystemDraft): Record<string, SystemValue> {
    return Object.fromEntries(fieldsOf(section).map((field) => [field.name, savedValue(field, draft[field.name])]));
}

/** The names of the visible fields that still need a value. A secret that is stored already needs none. */
export function missingFields(
    section: SystemSectionKey,
    draft: SystemDraft,
    storedSecrets: Record<string, boolean>,
): string[] {
    const values = systemValuesOf(section, draft);

    return fieldsOf(section)
        .filter(
            (field) =>
                field.isOptional !== true &&
                field.type !== 'boolean' &&
                field.type !== 'roles' &&
                field.type !== 'days' &&
                field.options?.includes('') !== true &&
                storedSecrets[field.name] !== true &&
                isShown(section, field.name, draft),
        )
        .filter((field) => {
            const value = values[field.name];

            return value === null || (Array.isArray(value) && value.length === 0);
        })
        .map((field) => field.name);
}

/** The server cannot know what the address bar shows, and that address works without any try. */
export function testInput(section: string): Record<string, string> {
    return section === 'general' ? { origin: window.location.origin } : {};
}

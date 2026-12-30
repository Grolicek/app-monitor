export type LivePart = 'problems' | 'traffic' | 'queues' | 'services' | 'checks' | 'schedule' | 'releases' | 'settings';

export interface LiveSignal {
    workspace: number;
    environment: number | null;
    parts: LivePart[];
}

type KeyPart = string | number;

const EVERYWHERE = ['overview', 'projects', 'project'];

const SHARED: Record<LivePart, string[]> = {
    problems: [...EVERYWHERE, 'problems', 'problem', 'problem-events', 'palette-problems'],
    traffic: EVERYWHERE,
    queues: [],
    services: EVERYWHERE,
    checks: [],
    schedule: [],
    releases: EVERYWHERE,
    settings: [...EVERYWHERE, 'channels', 'exports', 'members', 'health', 'environment', 'checks'],
};

const OF_ENVIRONMENT: Record<LivePart, string[]> = {
    problems: ['environment'],
    traffic: ['environment', 'metrics', 'groups', 'events'],
    queues: ['environment', 'queues'],
    services: ['environment'],
    checks: ['environment', 'checks'],
    schedule: ['environment', 'tasks'],
    releases: ['environment'],
    settings: [],
};

const EDITED_IN_FORMS = ['settings', 'issue-connection', 'invitation'];

function isPart(value: unknown): value is LivePart {
    return typeof value === 'string' && Object.hasOwn(SHARED, value);
}

export function parseSignal(text: string): LiveSignal | null {
    try {
        const value = JSON.parse(text) as Partial<LiveSignal> | null;

        if (typeof value?.workspace !== 'number' || !Array.isArray(value.parts)) {
            return null;
        }

        return {
            workspace: value.workspace,
            environment: typeof value.environment === 'number' ? value.environment : null,
            parts: value.parts.filter(isPart),
        };
    } catch {
        return null;
    }
}

export function keysOf(signal: LiveSignal): KeyPart[][] {
    const { environment } = signal;
    const keys = new Map<string, KeyPart[]>();
    const add = (key: KeyPart[]): void => void keys.set(JSON.stringify(key), key);

    for (const part of signal.parts) {
        SHARED[part].forEach((name) => add([name]));

        if (environment !== null) {
            OF_ENVIRONMENT[part].forEach((name) => add([name, environment]));
        }
    }

    return [...keys.values()];
}

export function isSafeToRefresh(key: readonly unknown[]): boolean {
    return !key.some((part) => typeof part === 'string' && EDITED_IN_FORMS.includes(part));
}

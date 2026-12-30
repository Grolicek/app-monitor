export function localPath(value: unknown): string {
    if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.includes('\\')) {
        return '/';
    }

    return value;
}

export const SETTINGS_SECTIONS = ['projects', 'channels', 'exports', 'members', 'workspace'] as const;

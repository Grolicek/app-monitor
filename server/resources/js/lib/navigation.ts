import {
    CircleArrowUp,
    Bell,
    BellRing,
    BookUser,
    DatabaseBackup,
    FolderTree,
    HeartPulse,
    History,
    KeyRound,
    Languages,
    LayoutGrid,
    ListChecks,
    LogIn,
    Mail,
    Palette,
    Settings2,
    Share2,
    SlidersHorizontal,
    UserRound,
} from '@lucide/vue';
import type { Component } from 'vue';

export function localPath(value: unknown): string {
    if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.includes('\\')) {
        return '/';
    }

    return value;
}

export type SectionArea = 'settings' | 'system' | 'account';

export interface SectionEntry {
    /** The route name, which is also the key of the label. */
    name: string;
    icon: Component;
    /** Further route names that belong to this entry. */
    also?: string[];
    /** Shown only until the guided setup is finished. */
    isUntilSetupEnds?: boolean;
}

export interface SectionGroup {
    key: string;
    entries: SectionEntry[];
}

/** The one place that lists every section. The side menu, the phone menu and the search read it. */
export const SECTIONS: Record<SectionArea, SectionGroup[]> = {
    settings: [
        {
            key: 'workspace',
            entries: [
                { name: 'settings-workspace', icon: Settings2 },
                {
                    name: 'settings-projects',
                    icon: FolderTree,
                    also: ['settings-project', 'settings-environment', 'settings-check'],
                },
            ],
        },
        {
            key: 'delivery',
            entries: [
                { name: 'settings-channels', icon: Bell, also: ['settings-channel'] },
                { name: 'settings-exports', icon: Share2, also: ['settings-export'] },
            ],
        },
        { key: 'trail', entries: [{ name: 'settings-audit', icon: History }] },
    ],
    system: [
        {
            key: 'server',
            entries: [
                { name: 'setup-overview', icon: ListChecks, isUntilSetupEnds: true },
                { name: 'system-status', icon: HeartPulse },
                { name: 'system-updates', icon: CircleArrowUp },
                { name: 'system-general', icon: SlidersHorizontal },
                { name: 'system-workspaces', icon: LayoutGrid },
            ],
        },
        {
            key: 'people',
            entries: [
                { name: 'system-security', icon: KeyRound },
                { name: 'system-directory', icon: BookUser },
                { name: 'system-sso', icon: LogIn },
            ],
        },
        {
            key: 'operation',
            entries: [
                { name: 'system-mail', icon: Mail },
                { name: 'system-alerting', icon: BellRing },
                { name: 'system-data', icon: DatabaseBackup },
            ],
        },
        { key: 'trail', entries: [{ name: 'system-audit', icon: History }] },
    ],
    account: [
        {
            key: 'account',
            entries: [
                { name: 'account', icon: UserRound },
                { name: 'account-security', icon: KeyRound },
                { name: 'account-notifications', icon: Bell },
                { name: 'account-appearance', icon: Palette },
                { name: 'account-language', icon: Languages },
            ],
        },
    ],
};

export function areaOf(routeName: string): SectionArea | null {
    return (['settings', 'system', 'account'] as const).find((area) => routeName.startsWith(area)) ?? null;
}

export function isCurrentSection(entry: SectionEntry, routeName: string): boolean {
    return entry.name === routeName || entry.also?.includes(routeName) === true;
}

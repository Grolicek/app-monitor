import {
    Activity,
    Blocks,
    FolderGit2,
    GitBranch,
    Globe,
    HeartPulse,
    Mail,
    MessagesSquare,
    ShieldCheck,
    Webhook,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { Channel, Check, Export, Status } from '@/api/types';

export interface RecordState {
    status: Status;
    /** The key of the text. */
    label: string;
}

const KIND_ICONS: Record<string, Component> = {
    mail: Mail,
    nextcloud_talk: MessagesSquare,
    webhook: Webhook,
    gitlab: FolderGit2,
    github: GitBranch,
    zabbix: Activity,
    http: Globe,
    certificate: ShieldCheck,
    health: HeartPulse,
};
const TURNED_OFF: RecordState = { status: 'unknown', label: 'common.off' };

export function kindIcon(type: string): Component {
    return KIND_ICONS[type] ?? Blocks;
}

export function channelState(channel: Channel): RecordState {
    if (!channel.isEnabled) {
        return TURNED_OFF;
    }

    if (channel.lastError !== null) {
        return { status: 'critical', label: 'channel.failing' };
    }

    return channel.lastDeliveredAt === null
        ? { status: 'unknown', label: 'channel.untried' }
        : { status: 'ok', label: 'channel.working' };
}

export function isPushed(entry: Export): boolean {
    return typeof entry.config.pushHost === 'string';
}

export function exportState(entry: Export): RecordState {
    if (!entry.isEnabled) {
        return TURNED_OFF;
    }

    if (isPushed(entry)) {
        return { status: 'ok', label: 'export.pushed' };
    }

    return entry.lastReadAt === null
        ? { status: 'unknown', label: 'export.neverRead' }
        : { status: 'ok', label: 'export.isRead' };
}

export function checkState(check: Check): RecordState {
    if (!check.isEnabled) {
        return TURNED_OFF;
    }

    return check.lastStatus === null
        ? { status: 'unknown', label: 'check.waiting' }
        : { status: check.lastStatus, label: `status.${check.lastStatus}` };
}

import type { ProblemActivity } from '@/api/types';

export interface ActivityText {
    key: string;
    values: Record<string, string>;
    until?: string;
}

function textValue(data: Record<string, unknown>, name: string): string | null {
    const value = data[name];

    return typeof value === 'string' && value !== '' ? value : null;
}

function describeNotified(data: Record<string, unknown>): ActivityText {
    const channels = Array.isArray(data.channels) ? data.channels.filter((name) => typeof name === 'string') : [];

    if (data.observed === true) {
        return channels.length === 0
            ? { key: 'observed', values: {} }
            : { key: 'observedChannels', values: { channel: channels.join(', ') } };
    }

    const channel = textValue(data, 'channel');

    return channel === null ? { key: 'notified', values: {} } : { key: 'notifiedChannel', values: { channel } };
}

export function describeActivity(activity: ProblemActivity): ActivityText {
    const { type, data } = activity;
    const by = activity.user?.name ?? '';
    const isByPerson = activity.user !== null;

    switch (type) {
        case 'assigned': {
            const name = textValue(data, 'ownerName');

            return name === null ? { key: 'unassigned', values: { by } } : { key: 'assigned', values: { by, name } };
        }
        case 'muted': {
            const until = textValue(data, 'until');

            return until === null ? { key: 'muted', values: { by } } : { key: 'mutedUntil', values: { by }, until };
        }
        case 'resolved':
            if (isByPerson) {
                return { key: 'resolvedBy', values: { by } };
            }

            return { key: data.cause === 'not_seen' ? 'resolvedNotSeen' : 'resolved', values: {} };
        case 'reopened':
            return isByPerson ? { key: 'reopenedBy', values: { by } } : { key: 'reopened', values: {} };
        case 'unmuted':
            return isByPerson ? { key: 'unmutedBy', values: { by } } : { key: 'unmuted', values: {} };
        case 'notified':
            return describeNotified(data);
        case 'notification_failed': {
            const channel = textValue(data, 'channel') ?? '';

            return { key: 'notificationFailed', values: { channel } };
        }
        case 'issue_created':
            return { key: 'issueCreated', values: {} };
        case 'issue_failed':
            return { key: 'issueFailed', values: {} };
        case 'issue_unlinked':
            return { key: 'issueUnlinked', values: {} };
        case 'opened':
        case 'worsened':
            return { key: type, values: {} };
        case 'acknowledged':
        case 'commented':
            return { key: type, values: { by } };
        default:
            return { key: 'other', values: { by, type } };
    }
}

export function issueLinkOf(activity: ProblemActivity): { url: string; id: string } | null {
    const url = textValue(activity.data, 'url');
    const id = textValue(activity.data, 'externalId');

    return url !== null && id !== null && /^https?:\/\//i.test(url) ? { url, id } : null;
}

export function noteOf(activity: ProblemActivity): string | null {
    const { data, type } = activity;

    if (type === 'issue_failed') {
        return textValue(data, 'reason');
    }

    return textValue(data, 'text') ?? textValue(data, 'error');
}

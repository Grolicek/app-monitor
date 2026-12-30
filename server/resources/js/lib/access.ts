import type { MemberAccess, PersonalNotifications, Role } from '@/api/types';

export const NO_NOTIFICATIONS: PersonalNotifications = {
    isEnabled: false,
    minimumSeverity: 'critical',
    projectIds: null,
};

function within(access: number[] | null, wanted: number[] | null): number[] | null {
    return access === null || wanted === null ? wanted : wanted.filter((id) => access.includes(id));
}

/** An owner sees every project, and nobody hears about a project outside the access. */
export function accessOf(values: {
    role: Role;
    projectIds: number[] | null;
    notifications: PersonalNotifications;
}): MemberAccess {
    const projectIds = values.role === 'owner' ? null : values.projectIds;

    return {
        role: values.role,
        projectIds,
        notifications: { ...values.notifications, projectIds: within(projectIds, values.notifications.projectIds) },
    };
}

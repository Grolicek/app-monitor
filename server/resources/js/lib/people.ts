import { BookUser, KeyRound, LogIn } from '@lucide/vue';
import type { Component } from 'vue';
import type { AccountSource, Member } from '@/api/types';

export const SOURCES: AccountSource[] = ['local', 'directory', 'sso'];

export const SOURCE_ICONS: Record<AccountSource, Component> = {
    local: KeyRound,
    directory: BookUser,
    sso: LogIn,
};

export type MemberState = 'active' | 'invited' | 'blocked';

export function stateOf(member: Member): MemberState {
    if (member.isBlocked) {
        return 'blocked';
    }

    return member.isPending === true ? 'invited' : 'active';
}

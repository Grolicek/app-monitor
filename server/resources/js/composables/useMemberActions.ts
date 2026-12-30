import { useRouter } from 'vue-router';
import type { Member } from '@/api/types';
import { useText } from '@/i18n';
import { useNotice } from './useNotice';
import { useRefresh } from './useRefresh';
import { useWorkspace } from './useWorkspace';

export function useMemberActions() {
    const { t } = useText();
    const router = useRouter();
    const { slug, api } = useWorkspace();
    const { refresh } = useRefresh();
    const { succeed } = useNotice();

    async function changed(member: Member, text = 'member.saved'): Promise<void> {
        await refresh('members', 'audit');
        succeed(t(text, { name: member.user.name }));
    }

    async function setBlocked(member: Member, isBlocked: boolean): Promise<void> {
        await api.value.updateMember(member.id, { isBlocked });
        await changed(member, isBlocked ? 'member.wasBlocked' : 'member.wasUnblocked');
    }

    async function remove(member: Member): Promise<void> {
        await api.value.deleteMember(member.id);
        await router.push({ name: 'users', params: { workspace: slug.value } });
        await changed(member, 'member.removed');
    }

    return { api, changed, setBlocked, remove };
}

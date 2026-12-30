<script setup lang="ts">
import { computed, ref } from 'vue';
import type { InvitedMember, Member, Role } from '@/api/types';
import MemberForm from '@/components/settings/MemberForm.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const ROLES: Role[] = ['viewer', 'member', 'owner'];
const { t } = useText();
const { api } = useWorkspace();
const { user, mailEnabled } = useSession();
const { refresh, attempt } = useRefresh();
const { succeed } = useNotice();
const members = usePolling({ key: ['members'], load: (client, signal) => client.members(signal), every: false });
const isInviting = ref(false);
const isLinkOpen = ref(false);
const isRemoving = ref(false);
const removed = ref<Member | null>(null);
const invitation = ref<{ name: string; url: string } | null>(null);
const roleOptions = computed(() => ROLES.map((role) => ({ value: role, label: t(`role.${role}`) })));

function invited(member: InvitedMember): void {
    const { name, email } = member.user;
    isInviting.value = false;

    if (member.inviteUrl !== null) {
        invitation.value = { name, url: member.inviteUrl };
        isLinkOpen.value = true;
    } else {
        succeed(member.isMailed ? t('member.mailed', { email }) : t('member.waiting', { name }));
    }
}

async function renewLink(member: Member): Promise<void> {
    await attempt(async () => {
        const answer = await api.value.createMember({
            name: member.user.name,
            email: member.user.email,
            role: member.role,
        });
        invited(answer);
    });
}

async function changeRole(member: Member, event: Event): Promise<void> {
    const select = event.target as HTMLSelectElement;
    const isSaved = await attempt(() => api.value.updateMember(member.id, { role: select.value as Role }));

    if (isSaved) {
        succeed(t('member.roleSaved', { name: member.user.name }));
        await refresh('members');
    } else {
        select.value = member.role;
    }
}

function askToRemove(member: Member): void {
    removed.value = member;
    isRemoving.value = true;
}

async function remove(): Promise<void> {
    if (removed.value !== null) {
        await api.value.deleteMember(removed.value.id);
        await refresh('members');
        succeed(t('member.removed', { name: removed.value.user.name }));
    }
}

setPageTitle(() => t('settings.members'));
</script>

<template>
    <div>
        <PageHead :title="t('settings.members')">
            <template #below
                ><p class="mt-1 max-w-prose text-ink-2">{{ t('member.text') }}</p></template
            >
            <template #actions
                ><button type="button" class="btn btn-primary" @click="isInviting = true">
                    {{ t('member.invite') }}
                </button></template
            >
        </PageHead>
        <QueryState :query="members" class="mt-7">
            <template #default="{ data }">
                <ul class="border-t border-line-strong">
                    <li
                        v-for="member in data"
                        :key="member.id"
                        class="grid items-center gap-x-6 gap-y-3 border-b border-line py-3.5 md:grid-cols-[minmax(0,1fr)_auto]"
                    >
                        <div class="min-w-0">
                            <h2 class="font-semibold">
                                {{ member.user.name
                                }}<span v-if="member.user.id === user?.id" class="font-normal text-ink-2"
                                    >, {{ t('member.you') }}</span
                                >
                            </h2>
                            <p class="text-sm break-words text-ink-2">
                                {{ member.user.email
                                }}<template v-if="member.isPending">, {{ t('member.pending') }}</template>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <button v-if="member.isPending" type="button" class="btn" @click="renewLink(member)">
                                {{ t(mailEnabled ? 'member.mailAgain' : 'member.newLink')
                                }}<span class="sr-only"> {{ member.user.name }}</span>
                            </button>
                            <select
                                class="control control-compact w-36"
                                :value="member.role"
                                :disabled="member.user.id === user?.id"
                                :aria-label="t('member.roleOf', { name: member.user.name })"
                                @change="changeRole(member, $event)"
                            >
                                <option v-for="option in roleOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                            <button
                                v-if="member.user.id !== user?.id"
                                type="button"
                                class="btn btn-quiet text-critical"
                                @click="askToRemove(member)"
                            >
                                {{ t('member.remove') }}<span class="sr-only"> {{ member.user.name }}</span>
                            </button>
                        </div>
                    </li>
                </ul>
            </template>
        </QueryState>
        <AppDialog v-model:open="isInviting" :title="t('member.invite')"><MemberForm @invited="invited" /></AppDialog>
        <AppDialog
            v-model:open="isLinkOpen"
            :title="t('member.linkTitle', { name: invitation?.name ?? '' })"
            :description="t('member.linkText')"
            width="wide"
            ><CopyValue v-if="invitation" :label="t('member.link')" :value="invitation.url"
        /></AppDialog>
        <ConfirmDialog
            v-if="removed"
            v-model:open="isRemoving"
            :title="t('member.removeQuestion', { name: removed.user.name })"
            :text="t('member.removeText')"
            :action="t('member.remove')"
            :run="remove"
        />
    </div>
</template>

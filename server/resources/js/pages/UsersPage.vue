<script setup lang="ts">
import { Ellipsis } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { InvitedMember, Member } from '@/api/types';
import OwnerOnly from '@/components/layout/OwnerOnly.vue';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import Moment from '@/components/ui/Moment.vue';
import PageHead from '@/components/ui/PageHead.vue';
import PersonMark from '@/components/ui/PersonMark.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SearchField from '@/components/ui/SearchField.vue';
import UserForm from '@/components/users/UserForm.vue';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const SEARCH_FROM = 6;
const { t } = useText();
const { api, isOwner } = useWorkspace();
const { user, mailEnabled } = useSession();
const { refresh, attempt } = useRefresh();
const { succeed } = useNotice();
const members = usePolling({ key: ['members'], load: (client, signal) => client.members(signal), every: false });
const projects = usePolling({ key: ['projects'], load: (client, signal) => client.projects(signal), every: false });
const search = ref('');
const chosen = ref<Member | null>(null);
const invitation = ref<{ name: string; url: string } | null>(null);
const isInviting = ref(false);
const isLinkOpen = ref(false);
const isEditing = ref(false);
const isBlocking = ref(false);
const isRemoving = ref(false);
const projectNames = computed(
    () => new Map((projects.data.value ?? []).map((project) => [project.id, project.name] as const)),
);
const shown = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();

    return (members.data.value ?? []).filter((member) =>
        `${member.user.name} ${member.user.email}`.toLocaleLowerCase().includes(term),
    );
});

function projectsIn(ids: number[] | null): string {
    if (ids === null) {
        return t('member.allProjects');
    }

    return ids.length === 0
        ? t('member.noProjects')
        : ids
              .map((id) => projectNames.value.get(id) ?? '')
              .filter(Boolean)
              .join(', ');
}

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

async function inviteAgain(member: Member): Promise<void> {
    await attempt(async () => {
        const { name, email } = member.user;
        invited(await api.value.createMember({ name, email, role: member.role }));
    });
}

function edit(member: Member): void {
    chosen.value = member;
    isEditing.value = true;
}

function saved(member: Member): void {
    isEditing.value = false;
    succeed(t('member.saved', { name: member.user.name }));
}

async function setBlocked(member: Member, isBlocked: boolean): Promise<void> {
    await api.value.updateMember(member.id, { isBlocked });
    await refresh('members');
    succeed(t(isBlocked ? 'member.wasBlocked' : 'member.wasUnblocked', { name: member.user.name }));
}

async function block(): Promise<void> {
    if (chosen.value !== null) {
        await setBlocked(chosen.value, true);
    }
}

async function remove(): Promise<void> {
    if (chosen.value !== null) {
        await api.value.deleteMember(chosen.value.id);
        await refresh('members');
        succeed(t('member.removed', { name: chosen.value.user.name }));
    }
}

function entriesFor(member: Member): MenuEntry[] {
    const entries: MenuEntry[] = [];

    if (member.isPending === true) {
        entries.push({
            key: 'again',
            label: t(mailEnabled.value ? 'member.mailAgain' : 'member.newLink'),
            select: () => void inviteAgain(member),
        });
    } else if (member.isBlocked) {
        entries.push({
            key: 'unblock',
            label: t('member.unblock'),
            select: () => void attempt(() => setBlocked(member, false)),
        });
    } else {
        entries.push({
            key: 'block',
            label: t('member.block'),
            select: () => {
                chosen.value = member;
                isBlocking.value = true;
            },
        });
    }

    entries.push({
        key: 'remove',
        label: t('member.remove'),
        isDanger: true,
        select: () => {
            chosen.value = member;
            isRemoving.value = true;
        },
    });

    return entries;
}

setPageTitle(() => t('nav.users'));
</script>

<template>
    <OwnerOnly v-if="!isOwner" />
    <div v-else class="page pt-6 pb-14 md:pt-8">
        <PageHead :title="t('nav.users')">
            <template #below
                ><p class="mt-1 max-w-prose text-ink-2">{{ t('member.text') }}</p></template
            >
            <template #actions
                ><button type="button" class="btn btn-primary" @click="isInviting = true">
                    {{ t('member.invite') }}
                </button></template
            >
        </PageHead>
        <QueryState :query="members" class="mt-6">
            <template #default="{ data }">
                <SearchField
                    v-if="data.length >= SEARCH_FROM"
                    v-model="search"
                    :label="t('member.search')"
                    class="mb-4 max-w-xs"
                />
                <p v-if="shown.length === 0" class="card px-5 py-8 text-ink-2" role="status">
                    {{ t('member.noMatch', { term: search }) }}
                </p>
                <div v-else class="data-table-stack">
                    <table class="data-table users-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ t('member.user') }}</th>
                                <th scope="col">{{ t('member.roleName') }}</th>
                                <th scope="col">{{ t('member.access') }}</th>
                                <th scope="col">{{ t('personal.column') }}</th>
                                <th scope="col">{{ t('member.twoFactor') }}</th>
                                <th scope="col">{{ t('member.lastSeen') }}</th>
                                <th scope="col">
                                    <span class="sr-only">{{ t('common.edit') }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in shown" :key="member.id">
                                <td>
                                    <div class="flex min-w-0 items-center gap-3">
                                        <PersonMark
                                            :name="member.user.name"
                                            :class="member.isBlocked ? 'grayscale' : undefined"
                                        />
                                        <div class="min-w-0">
                                            <p class="flex flex-wrap items-center gap-x-2">
                                                <strong class="font-semibold">{{ member.user.name }}</strong>
                                                <span v-if="member.user.id === user?.id" class="badge">{{
                                                    t('member.you')
                                                }}</span>
                                                <span v-if="member.isBlocked" class="badge" data-tone="critical">{{
                                                    t('member.blocked')
                                                }}</span>
                                                <span v-else-if="member.isPending" class="badge" data-tone="accent">{{
                                                    t('member.invited')
                                                }}</span>
                                            </p>
                                            <p class="text-sm break-words text-ink-2">{{ member.user.email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td :data-label="t('member.roleName')">{{ t(`role.${member.role}`) }}</td>
                                <td
                                    :data-label="t('member.access')"
                                    :class="member.projectIds?.length === 0 ? 'text-ink-2' : undefined"
                                >
                                    {{ projectsIn(member.projectIds) }}
                                </td>
                                <td :data-label="t('personal.column')">
                                    <span v-if="!member.notifications.isEnabled" class="text-ink-2">{{
                                        t('personal.off')
                                    }}</span>
                                    <template v-else>
                                        {{ t(`personal.${member.notifications.minimumSeverity}`) }}
                                        <span
                                            v-if="member.notifications.projectIds !== null"
                                            class="block text-sm text-ink-2"
                                            >{{ projectsIn(member.notifications.projectIds) }}</span
                                        >
                                    </template>
                                </td>
                                <td
                                    :data-label="t('member.twoFactor')"
                                    :class="member.hasTwoFactor ? undefined : 'text-ink-2'"
                                >
                                    {{ t(member.hasTwoFactor ? 'member.twoFactorOn' : 'member.twoFactorOff') }}
                                </td>
                                <td :data-label="t('member.lastSeen')" class="text-ink-2">
                                    <Moment :at="member.lastSeenAt" />
                                </td>
                                <td>
                                    <div v-if="member.user.id !== user?.id" class="flex gap-1 md:justify-end">
                                        <button
                                            type="button"
                                            class="btn"
                                            :aria-label="t('common.editThing', { thing: member.user.name })"
                                            @click="edit(member)"
                                        >
                                            {{ t('common.edit') }}
                                        </button>
                                        <ActionMenu
                                            :entries="entriesFor(member)"
                                            align="end"
                                            :label="t('member.more', { name: member.user.name })"
                                            trigger-class="btn btn-quiet btn-icon"
                                        >
                                            <Ellipsis :size="18" aria-hidden="true" />
                                        </ActionMenu>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </QueryState>
        <AppDialog v-model:open="isInviting" :title="t('member.invite')"
            ><UserForm :member="null" @invited="invited"
        /></AppDialog>
        <AppDialog
            v-model:open="isLinkOpen"
            :title="t('member.linkTitle', { name: invitation?.name ?? '' })"
            :description="t('member.linkText')"
            width="wide"
            ><CopyValue v-if="invitation" :label="t('member.link')" :value="invitation.url"
        /></AppDialog>
        <template v-if="chosen">
            <AppDialog v-model:open="isEditing" :title="chosen.user.name" :description="chosen.user.email"
                ><UserForm :key="chosen.id" :member="chosen" @saved="saved"
            /></AppDialog>
            <ConfirmDialog
                v-model:open="isBlocking"
                :title="t('member.blockQuestion', { name: chosen.user.name })"
                :text="t('member.blockText')"
                :action="t('member.block')"
                :run="block"
            />
            <ConfirmDialog
                v-model:open="isRemoving"
                :title="t('member.removeQuestion', { name: chosen.user.name })"
                :text="t('member.removeText')"
                :action="t('member.remove')"
                :run="remove"
            />
        </template>
    </div>
</template>

<script setup lang="ts">
import { UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Member } from '@/api/types';
import MemberBadges from '@/components/users/MemberBadges.vue';
import SourceMark from '@/components/users/SourceMark.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import FilterSelect from '@/components/ui/FilterSelect.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import PersonMark from '@/components/ui/PersonMark.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SegmentFilter from '@/components/ui/SegmentFilter.vue';
import { usePolling } from '@/composables/usePolling';
import { useProjectNames } from '@/composables/useProjectNames';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { SOURCES, stateOf } from '@/lib/people';

const { t } = useText();
const { slug } = useWorkspace();
const { projectsIn } = useProjectNames();
const members = usePolling({ key: ['members'], load: (api, signal) => api.members(signal), every: false });
const search = ref('');
const source = ref('');
const role = ref('');
const state = ref('');

const columns = computed<Column<Member>[]>(() => [
    { key: 'person', label: t('member.user'), sortBy: (member) => member.user.name },
    { key: 'source', label: t('member.source'), sortBy: (member) => member.source },
    { key: 'role', label: t('member.roleName'), sortBy: (member) => member.role },
    { key: 'projects', label: t('member.access') },
    { key: 'emails', label: t('personal.column') },
    { key: 'seen', label: t('member.lastSeen'), sortBy: (member) => member.lastSeenAt ?? '' },
]);
const found = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();

    return (members.data.value ?? []).filter(
        (member) =>
            `${member.user.name} ${member.user.email}`.toLocaleLowerCase().includes(term) &&
            (role.value === '' || member.role === role.value) &&
            (state.value === '' || stateOf(member) === state.value),
    );
});
const shown = computed(() => found.value.filter((member) => source.value === '' || member.source === source.value));
const segments = computed(() => [
    { value: '', label: t('source.all'), count: found.value.length },
    ...SOURCES.map((entry) => ({
        value: entry,
        label: t(`source.${entry}`),
        count: found.value.filter((member) => member.source === entry).length,
    })),
]);
const roles = computed(() => [
    { value: '', label: t('member.anyRole') },
    ...['owner', 'member', 'viewer'].map((value) => ({ value, label: t(`role.${value}`) })),
]);
const states = computed(() => [
    { value: '', label: t('member.anyState') },
    ...['active', 'invited', 'blocked'].map((value) => ({ value, label: t(`member.state.${value}`) })),
]);

function clear(): void {
    search.value = '';
    source.value = '';
    role.value = '';
    state.value = '';
}
</script>

<template>
    <PageFrame :title="t('nav.users')" :text="t('member.text')">
        <template #actions>
            <RouterLink :to="{ name: 'user-new', params: { workspace: slug } }" class="btn btn-primary">
                <UserPlus :size="16" aria-hidden="true" />{{ t('member.add') }}
            </RouterLink>
        </template>
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <SearchField v-model="search" :label="t('member.search')" class="w-full sm:w-72" />
            <FilterSelect
                v-model="role"
                :label="t('member.roleName')"
                :options="roles"
                class="min-w-36 flex-1 sm:flex-none"
            />
            <FilterSelect
                v-model="state"
                :label="t('member.stateName')"
                :options="states"
                class="min-w-36 flex-1 sm:flex-none"
            />
            <SegmentFilter v-model="source" :label="t('member.source')" :segments="segments" class="lg:ml-auto" />
        </div>
        <QueryState :query="members" skeleton="table" :columns="6">
            <DataTable
                v-if="shown.length > 0"
                :label="t('nav.users')"
                :columns="columns"
                :rows="shown"
                :to="(member) => ({ name: 'user', params: { workspace: slug, member: member.id } })"
            >
                <template #person="{ row }">
                    <div class="flex min-w-0 items-center gap-3">
                        <PersonMark :name="row.user.name" :class="row.isBlocked ? 'grayscale' : undefined" />
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-x-2">
                                <RouterLink
                                    :to="{ name: 'user', params: { workspace: slug, member: row.id } }"
                                    class="font-semibold no-underline hover:underline"
                                    >{{ row.user.name }}</RouterLink
                                >
                                <MemberBadges :member="row" />
                            </p>
                            <p class="text-sm break-words text-ink-2">{{ row.user.email }}</p>
                        </div>
                    </div>
                </template>
                <template #source="{ row }"><SourceMark :source="row.source" /></template>
                <template #role="{ row }">{{ t(`role.${row.role}`) }}</template>
                <template #projects="{ row }">
                    <span :class="row.projectIds?.length === 0 ? 'text-ink-2' : undefined">{{
                        projectsIn(row.projectIds)
                    }}</span>
                </template>
                <template #emails="{ row }">
                    <span v-if="row.notifications.isEnabled">{{
                        t(`personal.${row.notifications.minimumSeverity}`)
                    }}</span>
                    <span v-else class="text-ink-2">{{ t('personal.off') }}</span>
                </template>
                <template #seen="{ row }"><Moment :at="row.lastSeenAt" class="text-ink-2" /></template>
            </DataTable>
            <div v-else class="card px-6 py-10 text-center" role="status">
                <p class="font-semibold">{{ t('member.noMatch') }}</p>
                <button type="button" class="btn mt-4" @click="clear">{{ t('member.clear') }}</button>
            </div>
        </QueryState>
    </PageFrame>
</template>

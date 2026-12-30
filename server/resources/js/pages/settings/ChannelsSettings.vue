<script setup lang="ts">
import { computed } from 'vue';
import type { Channel } from '@/api/types';
import RecordCell from '@/components/settings/RecordCell.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useChannels } from '@/composables/useModuleRecords';
import { useProjectNames } from '@/composables/useProjectNames';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { channelState } from '@/lib/moduleStates';

const { t } = useText();
const { slug } = useWorkspace();
const { projectsIn } = useProjectNames();
const channels = useChannels();
const columns = computed<Column<Channel>[]>(() => [
    { key: 'channel', label: t('channel.one'), sortBy: (channel) => channel.name },
    { key: 'severity', label: t('channel.severityName'), sortBy: (channel) => channel.minimumSeverity },
    { key: 'projects', label: t('nav.projects') },
    { key: 'delivered', label: t('channel.lastDelivered'), sortBy: (channel) => channel.lastDeliveredAt ?? '' },
    { key: 'state', label: t('module.state'), sortBy: (channel) => channelState(channel).status },
]);

const placeOf = (channel: number | 'new') => ({
    name: 'settings-channel',
    params: { workspace: slug.value, channel },
});
</script>

<template>
    <PageFrame :title="t('section.settings-channels')" :text="t('channel.text')">
        <template v-if="channels.data.value?.length !== 0" #actions>
            <RouterLink :to="placeOf('new')" class="btn btn-primary">{{ t('channel.create') }}</RouterLink>
        </template>
        <QueryState :query="channels" skeleton="table" :count="3" :columns="5">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('channel.none')" :text="t('channel.noneText')">
                    <RouterLink :to="placeOf('new')" class="btn btn-primary">{{ t('channel.create') }}</RouterLink>
                </EmptyState>
                <DataTable
                    v-else
                    :label="t('section.settings-channels')"
                    :columns="columns"
                    :rows="data"
                    :to="(channel) => placeOf(channel.id)"
                    :is-muted="(channel) => !channel.isEnabled"
                >
                    <template #channel="{ row }">
                        <RecordCell :name="row.name" :type="row.type" :to="placeOf(row.id)" />
                    </template>
                    <template #severity="{ row }">
                        {{ t(`personal.${row.minimumSeverity}`) }}
                        <span v-if="row.isEscalation" class="block text-sm text-ink-2">{{
                            t('channel.escalationShort')
                        }}</span>
                    </template>
                    <template #projects="{ row }">{{ projectsIn(row.projectIds) }}</template>
                    <template #delivered="{ row }"><Moment :at="row.lastDeliveredAt" class="text-ink-2" /></template>
                    <template #state="{ row }">
                        <StatusMark :status="channelState(row).status" :label="t(channelState(row).label)" />
                    </template>
                </DataTable>
                <p class="mt-4 text-sm text-ink-2">
                    {{ t('personal.manage') }}
                    <RouterLink :to="{ name: 'users', params: { workspace: slug } }" class="link">{{
                        t('personal.open')
                    }}</RouterLink>
                </p>
            </template>
        </QueryState>
    </PageFrame>
</template>

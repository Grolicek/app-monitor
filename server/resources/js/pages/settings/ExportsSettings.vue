<script setup lang="ts">
import { computed } from 'vue';
import type { Export } from '@/api/types';
import RecordCell from '@/components/settings/RecordCell.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useExports } from '@/composables/useModuleRecords';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { exportState } from '@/lib/moduleStates';

const { t } = useText();
const { slug } = useWorkspace();
const exports = useExports();
const columns = computed<Column<Export>[]>(() => [
    { key: 'export', label: t('export.one'), sortBy: (entry) => entry.name },
    { key: 'token', label: t('connect.token') },
    { key: 'read', label: t('export.lastRead'), sortBy: (entry) => entry.lastReadAt ?? '' },
    { key: 'summary', label: t('export.summarized'), sortBy: (entry) => entry.summarizedAt ?? '' },
    { key: 'state', label: t('module.state'), sortBy: (entry) => exportState(entry).status },
]);

const placeOf = (entry: number | 'new') => ({
    name: 'settings-export',
    params: { workspace: slug.value, export: entry },
});
</script>

<template>
    <PageFrame :title="t('section.settings-exports')" :text="t('export.text')">
        <template v-if="exports.data.value?.length !== 0" #actions>
            <RouterLink :to="placeOf('new')" class="btn btn-primary">{{ t('export.create') }}</RouterLink>
        </template>
        <QueryState :query="exports" skeleton="table" :count="2" :columns="5">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('export.none')" :text="t('export.noneText')">
                    <RouterLink :to="placeOf('new')" class="btn btn-primary">{{ t('export.create') }}</RouterLink>
                </EmptyState>
                <DataTable
                    v-else
                    :label="t('section.settings-exports')"
                    :columns="columns"
                    :rows="data"
                    :to="(entry) => placeOf(entry.id)"
                    :is-muted="(entry) => !entry.isEnabled"
                >
                    <template #export="{ row }">
                        <RecordCell :name="row.name" :type="row.type" :to="placeOf(row.id)" />
                    </template>
                    <template #token="{ row }"
                        ><span class="font-mono text-sm text-ink-2">…{{ row.tokenHint }}</span></template
                    >
                    <template #read="{ row }"><Moment :at="row.lastReadAt" class="text-ink-2" /></template>
                    <template #summary="{ row }"><Moment :at="row.summarizedAt" class="text-ink-2" /></template>
                    <template #state="{ row }">
                        <StatusMark :status="exportState(row).status" :label="t(exportState(row).label)" />
                    </template>
                </DataTable>
            </template>
        </QueryState>
    </PageFrame>
</template>

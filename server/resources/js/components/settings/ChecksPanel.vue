<script setup lang="ts">
import { computed } from 'vue';
import type { Check } from '@/api/types';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PanelIntro from '@/components/ui/PanelIntro.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useChecks } from '@/composables/useModuleRecords';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { checkState } from '@/lib/moduleStates';
import RecordCell from './RecordCell.vue';

const props = defineProps<{ environmentId: number }>();
const { t, known } = useText();
const { slug } = useWorkspace();
const checks = useChecks(() => props.environmentId);
const columns = computed<Column<Check>[]>(() => [
    { key: 'check', label: t('check.one'), sortBy: (check) => check.name },
    { key: 'result', label: t('check.result') },
    { key: 'interval', label: t('check.interval'), sortBy: (check) => check.intervalSeconds },
    { key: 'run', label: t('check.lastRun'), sortBy: (check) => check.lastRunAt ?? '' },
    { key: 'state', label: t('module.state'), sortBy: (check) => checkState(check).status },
]);

const placeOf = (check: number | 'new') => ({
    name: 'settings-check',
    params: { workspace: slug.value, environment: props.environmentId, check },
});
</script>

<template>
    <div>
        <PanelIntro :text="t('check.text')">
            <RouterLink v-if="checks.data.value?.length !== 0" :to="placeOf('new')" class="btn btn-primary">{{
                t('check.create')
            }}</RouterLink>
        </PanelIntro>
        <QueryState :query="checks" skeleton="table" :count="2" :columns="5">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('check.none')" :text="t('check.noneText')">
                    <RouterLink :to="placeOf('new')" class="btn btn-primary">{{ t('check.create') }}</RouterLink>
                </EmptyState>
                <DataTable
                    v-else
                    :label="t('check.title')"
                    :columns="columns"
                    :rows="data"
                    :to="(check) => placeOf(check.id)"
                    :is-muted="(check) => !check.isEnabled"
                >
                    <template #check="{ row }">
                        <RecordCell :name="row.name" :type="row.type" :to="placeOf(row.id)" />
                    </template>
                    <template #result="{ row }">{{ row.lastSummary ?? t('common.none') }}</template>
                    <template #interval="{ row }">{{
                        known(`module.every.${row.intervalSeconds}`, `${row.intervalSeconds} s`)
                    }}</template>
                    <template #run="{ row }"><Moment :at="row.lastRunAt" class="text-ink-2" /></template>
                    <template #state="{ row }">
                        <StatusMark :status="checkState(row).status" :label="t(checkState(row).label)" />
                    </template>
                </DataTable>
            </template>
        </QueryState>
    </div>
</template>

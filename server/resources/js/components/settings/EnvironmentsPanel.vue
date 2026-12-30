<script setup lang="ts">
import { computed, ref } from 'vue';
import type { WithToken } from '@/api/endpoints';
import type { EnvironmentDetail, EnvironmentSummary, Project } from '@/api/types';
import AppDialog from '@/components/ui/AppDialog.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PanelIntro from '@/components/ui/PanelIntro.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import ConnectGuide from './ConnectGuide.vue';
import EnvironmentForm from './EnvironmentForm.vue';

const props = defineProps<{ project: Project }>();
const { t } = useText();
const { slug } = useWorkspace();
const isAdding = ref(false);
const created = ref<{ name: string; token: string } | null>(null);
const rows = computed(() => props.project.environments.map((entry) => ({ ...entry, id: entry.environmentId })));
const columns = computed<Column<EnvironmentSummary & { id: number }>[]>(() => [
    { key: 'environment', label: t('environment.one'), sortBy: (row) => row.environmentName },
    { key: 'data', label: t('environment.lastEvent'), sortBy: (row) => row.lastEventAt ?? '' },
    { key: 'state', label: t('module.state'), sortBy: (row) => row.status },
]);

const placeOf = (id: number) => ({ name: 'settings-environment', params: { workspace: slug.value, environment: id } });

function showToken(environment: WithToken<EnvironmentDetail>): void {
    isAdding.value = false;
    created.value = { name: environment.environmentName, token: environment.token };
}
</script>

<template>
    <div class="space-y-6">
        <ConnectGuide
            v-if="created"
            :key="created.token"
            :name="created.name"
            :token="created.token"
            :platform="project.platform"
        />
        <div>
            <PanelIntro :text="t('project.environmentsText')">
                <button v-if="rows.length > 0" type="button" class="btn btn-primary" @click="isAdding = true">
                    {{ t('environment.create') }}
                </button>
            </PanelIntro>
            <EmptyState v-if="rows.length === 0" :title="t('projects.noEnvironment')" :text="t('environment.noneText')">
                <button type="button" class="btn btn-primary" @click="isAdding = true">
                    {{ t('environment.create') }}
                </button>
            </EmptyState>
            <DataTable
                v-else
                :label="t('project.environments')"
                :columns="columns"
                :rows="rows"
                :to="(row) => placeOf(row.id)"
            >
                <template #environment="{ row }">
                    <RouterLink :to="placeOf(row.id)" class="font-semibold no-underline hover:underline">{{
                        row.environmentName
                    }}</RouterLink>
                </template>
                <template #data="{ row }">
                    <Moment v-if="row.lastEventAt" :at="row.lastEventAt" class="text-ink-2" />
                    <span v-else class="text-ink-2">{{ t('environment.waiting') }}</span>
                </template>
                <template #state="{ row }"><StatusMark :status="row.status" /></template>
            </DataTable>
        </div>
        <AppDialog v-model:open="isAdding" :title="t('environment.create')"
            ><EnvironmentForm :project="project.slug" @created="showToken"
        /></AppDialog>
    </div>
</template>

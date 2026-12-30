<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import type { Project, Status } from '@/api/types';
import ProjectForm from '@/components/settings/ProjectForm.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { worstStatus } from '@/lib/services';

const { t, known } = useText();
const router = useRouter();
const { slug } = useWorkspace();
const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: false });
const isCreating = ref(false);
const statusOf = (project: Project): Status => worstStatus(project.environments);
const columns = computed<Column<Project>[]>(() => [
    { key: 'project', label: t('project.one'), sortBy: (project) => project.name },
    { key: 'platform', label: t('project.platform'), sortBy: (project) => project.platform },
    { key: 'environments', label: t('project.environments'), sortBy: (project) => project.environments.length },
    { key: 'state', label: t('module.state'), sortBy: statusOf },
]);

const placeOf = (project: Project, section = '') => ({
    name: 'settings-project',
    params: { workspace: slug.value, project: project.slug, section },
});

function openCreated(project: Project): void {
    isCreating.value = false;
    void router.push(placeOf(project, 'environments'));
}
</script>

<template>
    <PageFrame :title="t('section.settings-projects')" :text="t('project.text')">
        <template v-if="projects.data.value?.length !== 0" #actions>
            <button type="button" class="btn btn-primary" @click="isCreating = true">{{ t('project.create') }}</button>
        </template>
        <QueryState :query="projects" skeleton="table" :count="4" :columns="4">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('project.none')" :text="t('project.noneText')">
                    <button type="button" class="btn btn-primary" @click="isCreating = true">
                        {{ t('project.create') }}
                    </button>
                </EmptyState>
                <DataTable
                    v-else
                    :label="t('section.settings-projects')"
                    :columns="columns"
                    :rows="data"
                    :to="(project) => placeOf(project)"
                >
                    <template #project="{ row }">
                        <span class="flex flex-wrap items-center gap-x-2">
                            <RouterLink :to="placeOf(row)" class="font-semibold no-underline hover:underline">{{
                                row.name
                            }}</RouterLink>
                            <span v-if="row.observeOnly" class="badge">{{ t('projects.observing') }}</span>
                        </span>
                    </template>
                    <template #platform="{ row }">{{ known(`platform.${row.platform}`, row.platform) }}</template>
                    <template #environments="{ row }">
                        <ul v-if="row.environments.length > 0" class="flex flex-wrap gap-x-4 gap-y-1">
                            <li v-for="environment in row.environments" :key="environment.environmentId">
                                <RouterLink
                                    :to="{
                                        name: 'settings-environment',
                                        params: { workspace: slug, environment: environment.environmentId },
                                    }"
                                    class="link"
                                    >{{ environment.environmentName }}</RouterLink
                                >
                            </li>
                        </ul>
                        <span v-else class="text-ink-2">{{ t('projects.noEnvironment') }}</span>
                    </template>
                    <template #state="{ row }"><StatusMark :status="statusOf(row)" /></template>
                </DataTable>
            </template>
        </QueryState>
        <AppDialog v-model:open="isCreating" :title="t('project.create')"
            ><ProjectForm @saved="openCreated"
        /></AppDialog>
    </PageFrame>
</template>

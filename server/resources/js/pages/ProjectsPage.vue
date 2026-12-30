<script setup lang="ts">
import type { Project } from '@/api/types';
import StripSheet, { type StripGroup } from '@/components/charts/StripSheet.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { POLL, usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, known } = useText();
const { slug, isOwner } = useWorkspace();
const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: POLL.normal });

const linkTo = (project: Project) => ({ name: 'project', params: { workspace: slug.value, project: project.slug } });
const emptyOf = (list: Project[]): Project[] => list.filter((project) => project.environments.length === 0);

function groupsOf(list: Project[]): StripGroup[] {
    return list
        .filter((project) => project.environments.length > 0)
        .map((project) => ({
            key: project.slug,
            title: project.name,
            note: [
                known(`platform.${project.platform}`, project.platform),
                ...(project.observeOnly ? [t('projects.observing')] : []),
            ].join(', '),
            to: linkTo(project),
            environments: project.environments,
        }));
}
</script>

<template>
    <PageFrame :title="t('nav.projects')">
        <template v-if="isOwner" #actions>
            <RouterLink :to="{ name: 'settings-projects', params: { workspace: slug } }" class="btn">{{
                t('projects.manage')
            }}</RouterLink>
        </template>
        <QueryState :query="projects" skeleton="chart">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('projects.none')" :text="t('projects.noneText')">
                    <RouterLink
                        v-if="isOwner"
                        :to="{ name: 'settings-projects', params: { workspace: slug } }"
                        class="btn btn-primary"
                        >{{ t('projects.manage') }}</RouterLink
                    >
                </EmptyState>
                <template v-else>
                    <StripSheet v-if="groupsOf(data).length > 0" :groups="groupsOf(data)" :shows-project="false" />
                    <ul v-if="emptyOf(data).length > 0" class="card-list mt-6">
                        <li
                            v-for="project in emptyOf(data)"
                            :key="project.id"
                            class="flex flex-wrap items-baseline gap-x-3 border-b border-line py-3"
                        >
                            <RouterLink :to="linkTo(project)" class="font-semibold no-underline hover:underline">{{
                                project.name
                            }}</RouterLink>
                            <span class="text-ink-2">{{ t('projects.noEnvironment') }}</span>
                        </li>
                    </ul>
                </template>
            </template>
        </QueryState>
    </PageFrame>
</template>

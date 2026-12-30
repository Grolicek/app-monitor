<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import ProjectForm from '@/components/settings/ProjectForm.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import type { Project } from '@/api/types';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, known } = useText();
const router = useRouter();
const { slug } = useWorkspace();
const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: false });
const isCreating = ref(false);

function openProject(project: Project): void {
    isCreating.value = false;
    void router.push({ name: 'settings-project', params: { workspace: slug.value, project: project.slug } });
}

setPageTitle(() => t('settings.projects'));
</script>

<template>
    <div>
        <PageHead :title="t('settings.projects')">
            <template #actions
                ><button type="button" class="btn btn-primary" @click="isCreating = true">
                    {{ t('project.create') }}
                </button></template
            >
        </PageHead>
        <QueryState :query="projects" class="mt-7">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('project.none')" :text="t('project.noneText')" />
                <div v-else class="border-t border-line-strong">
                    <section
                        v-for="project in data"
                        :key="project.id"
                        class="grid gap-x-8 gap-y-2 border-b border-line py-4 md:grid-cols-[14rem_minmax(0,1fr)]"
                    >
                        <div>
                            <h2 class="font-semibold">
                                <RouterLink
                                    :to="{
                                        name: 'settings-project',
                                        params: { workspace: slug, project: project.slug },
                                    }"
                                    class="link"
                                    >{{ project.name }}</RouterLink
                                >
                            </h2>
                            <p class="text-sm text-ink-2">
                                {{ known(`platform.${project.platform}`, project.platform)
                                }}<template v-if="project.observeOnly">, {{ t('projects.observing') }}</template>
                            </p>
                        </div>
                        <ul class="flex flex-wrap gap-x-6 gap-y-1">
                            <li v-for="environment in project.environments" :key="environment.environmentId">
                                <RouterLink
                                    :to="{
                                        name: 'settings-environment',
                                        params: { workspace: slug, environment: environment.environmentId },
                                    }"
                                    class="link"
                                    >{{ environment.environmentName }}</RouterLink
                                >
                            </li>
                            <li v-if="project.environments.length === 0" class="text-ink-2">
                                {{ t('projects.noEnvironment') }}
                            </li>
                        </ul>
                    </section>
                </div>
            </template>
        </QueryState>
        <AppDialog v-model:open="isCreating" :title="t('project.create')"
            ><ProjectForm @saved="openProject"
        /></AppDialog>
    </div>
</template>

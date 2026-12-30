<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { Project } from '@/api/types';
import EnvironmentsPanel from '@/components/settings/EnvironmentsPanel.vue';
import IssuesPanel from '@/components/settings/IssuesPanel.vue';
import ProjectForm from '@/components/settings/ProjectForm.vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import PanelIntro from '@/components/ui/PanelIntro.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useNotice } from '@/composables/useNotice';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useSectionTabs } from '@/composables/useSectionTabs';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const route = useRoute();
const router = useRouter();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const projectSlug = computed(() => String(route.params.project));
const project = usePolling({
    key: () => ['project', projectSlug.value],
    load: (client, signal) => client.project(projectSlug.value, signal),
});
const { section, tabs } = useSectionTabs(() => [
    { key: 'general', label: t('project.general') },
    {
        key: 'environments',
        label: t('project.environments'),
        count: project.data.value && String(project.data.value.environments.length),
    },
    { key: 'issues', label: t('issue.title') },
]);
const list = computed(() => ({ name: 'settings-projects', params: { workspace: slug.value } }));

function followRename(saved: Project): void {
    if (saved.slug !== projectSlug.value) {
        void router.replace({ name: 'settings-project', params: { workspace: slug.value, project: saved.slug } });
    }
}

async function remove(): Promise<void> {
    await api.value.deleteProject(projectSlug.value);
    await router.push(list.value);
    await refresh('projects', 'overview', 'problems');
    succeed(t('project.deleted'));
}
</script>

<template>
    <PageFrame
        :query="project"
        :title="project.data.value?.name ?? null"
        :crumbs="[{ label: t('section.settings-projects'), to: list }]"
        :tabs="tabs"
        :tabs-label="t('project.sections')"
    >
        <template v-if="project.data.value?.observeOnly" #badges>
            <span class="badge">{{ t('projects.observing') }}</span>
        </template>
        <QueryState :query="project" :skeleton="section === 'environments' ? 'table' : 'form'" :count="3" :columns="3">
            <template #default="{ data }">
                <EnvironmentsPanel v-if="section === 'environments'" :key="data.id" :project="data" />
                <div v-else-if="section === 'issues'">
                    <PanelIntro :text="t('issue.text')" />
                    <IssuesPanel :key="data.id" :project="data.slug" />
                </div>
                <div v-else class="space-y-6">
                    <ProjectForm :key="data.id" :project="data" @saved="followRename" />
                    <DeleteSection
                        :title="t('module.part.removal')"
                        :text="t('project.deleteText')"
                        :action="t('project.delete')"
                        :question="t('project.deleteQuestion', { name: data.name })"
                        :run="remove"
                    />
                </div>
            </template>
        </QueryState>
    </PageFrame>
</template>

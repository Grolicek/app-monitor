<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ChecksPanel from '@/components/settings/ChecksPanel.vue';
import ConnectGuide from '@/components/settings/ConnectGuide.vue';
import EnvironmentForm from '@/components/settings/EnvironmentForm.vue';
import LimitsForm from '@/components/settings/LimitsForm.vue';
import ServicesPanel from '@/components/settings/ServicesPanel.vue';
import TokenRow from '@/components/settings/TokenRow.vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import FormSection from '@/components/ui/FormSection.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import PanelIntro from '@/components/ui/PanelIntro.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useNotice } from '@/composables/useNotice';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useSectionTabs } from '@/composables/useSectionTabs';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { id, query, environment } = useEnvironment();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const projects = usePolling({ key: ['projects'], load: (client, signal) => client.projects(signal), every: false });
const platform = computed(
    () => projects.data.value?.find((project) => project.slug === environment.value?.projectSlug)?.platform,
);
const fresh = ref<{ id: number; token: string } | null>(null);
const { section, tabs } = useSectionTabs(() => [
    { key: 'general', label: t('project.general') },
    {
        key: 'services',
        label: t('environment.pane.services'),
        count: environment.value === null ? undefined : String(environment.value.serviceList.length),
    },
    { key: 'checks', label: t('check.title') },
    { key: 'limits', label: t('limits.title') },
]);
const fullName = computed(() =>
    environment.value === null ? undefined : `${environment.value.projectName} ${environment.value.environmentName}`,
);
const crumbs = computed(() => {
    const workspace = slug.value;
    const start = [{ label: t('section.settings-projects'), to: { name: 'settings-projects', params: { workspace } } }];

    return environment.value === null
        ? start
        : [...start, { label: environment.value.projectName, to: projectOf(environment.value.projectSlug) }];
});

function projectOf(project: string) {
    return { name: 'settings-project', params: { workspace: slug.value, project, section: 'environments' } };
}

async function renew(): Promise<void> {
    const { token } = await api.value.renewEnvironmentToken(id.value);
    fresh.value = { id: id.value, token };
    await refresh('environment');
}

async function remove(project: string): Promise<void> {
    await api.value.deleteEnvironment(id.value);
    await router.push(projectOf(project));
    await refresh('projects', 'project', 'overview', 'problems');
    succeed(t('environment.deleted'));
}
</script>

<template>
    <PageFrame
        :query="query"
        :title="environment?.environmentName ?? null"
        :document-title="fullName"
        :crumbs="crumbs"
        :tabs="tabs"
        :tabs-label="t('environment.sections')"
    >
        <template v-if="environment" #badges><StatusMark :status="environment.status" /></template>
        <ChecksPanel v-if="section === 'checks'" :environment-id="id" />
        <QueryState v-else :query="query" :skeleton="section === 'services' ? 'table' : 'form'">
            <template #default="{ data }">
                <ServicesPanel v-if="section === 'services'" :services="data.serviceList" />
                <div v-else-if="section === 'limits'">
                    <PanelIntro :text="t('limits.text')" />
                    <LimitsForm :key="data.environmentId" :environment="data" />
                </div>
                <div v-else class="space-y-6">
                    <ConnectGuide
                        v-if="fresh?.id === data.environmentId"
                        :key="fresh.token"
                        :name="data.environmentName"
                        :token="fresh.token"
                        :platform="platform"
                    />
                    <EnvironmentForm :key="data.environmentId" :project="data.projectSlug" :environment="data" />
                    <section class="card">
                        <FormSection :title="t('environment.connection')">
                            <TokenRow
                                :text="t('environment.tokenText', { hint: data.tokenHint })"
                                :warning="t('environment.renewText')"
                                :renew="renew"
                            />
                        </FormSection>
                    </section>
                    <DeleteSection
                        :title="t('module.part.removal')"
                        :text="t('environment.deleteText')"
                        :action="t('environment.delete')"
                        :question="t('environment.deleteQuestion', { name: fullName ?? '' })"
                        :run="() => remove(data.projectSlug)"
                    />
                </div>
            </template>
        </QueryState>
    </PageFrame>
</template>

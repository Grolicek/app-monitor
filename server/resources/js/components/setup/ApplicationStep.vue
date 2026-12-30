<script setup lang="ts">
import { computed, ref, watch, watchEffect } from 'vue';
import type { WithToken } from '@/api/endpoints';
import type { EnvironmentDetail, EnvironmentSummary, Project } from '@/api/types';
import ConnectGuide from '@/components/settings/ConnectGuide.vue';
import EnvironmentForm from '@/components/settings/EnvironmentForm.vue';
import ProjectForm from '@/components/settings/ProjectForm.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import FormSection from '@/components/ui/FormSection.vue';
import QueryState from '@/components/ui/QueryState.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import WaitingLine from '@/components/ui/WaitingLine.vue';
import { POLL, usePolling } from '@/composables/usePolling';
import { homeWorkspace } from '@/composables/useSession';
import { useSetup } from '@/composables/useSetup';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import StepActions from './StepActions.vue';

const ARRIVAL_MS = 3000;
const PAUSED = 0;
const { t } = useText();
const { slug, api } = useWorkspace();
const { report } = useSetup();
const every = ref<number>(ARRIVAL_MS);
const projects = usePolling({ key: ['projects'], load: (client, signal) => client.projects(signal), every });
const fresh = ref<{ environmentId: number; token: string } | null>(null);

function reportsIn(project: Project): EnvironmentSummary | undefined {
    return project.environments.find(({ lastEventAt }) => lastEventAt !== null);
}

const reporting = computed(() => (projects.data.value ?? []).map(reportsIn).find((entry) => entry !== undefined));
const project = computed(() => {
    const all = projects.data.value ?? [];

    return all.find(({ environments }) => environments.length === 0) ?? all.at(-1);
});
const environment = computed(() => project.value?.environments.at(-1));
const token = computed(() =>
    fresh.value !== null && fresh.value.environmentId === environment.value?.environmentId ? fresh.value.token : null,
);

function keepToken(created: WithToken<EnvironmentDetail>): void {
    fresh.value = { environmentId: created.environmentId, token: created.token };
}

async function renewToken(): Promise<void> {
    if (environment.value !== undefined) {
        const { environmentId } = environment.value;
        const answer = await api.value.renewEnvironmentToken(environmentId);
        fresh.value = { environmentId, token: answer.token };
    }
}

watchEffect(() => {
    const isWaiting = environment.value !== undefined && reporting.value === undefined;
    const isFilledIn = projects.data.value !== undefined && environment.value === undefined;
    every.value = isWaiting ? ARRIVAL_MS : isFilledIn ? PAUSED : POLL.normal;
});
watch(reporting, () => void report.refetch());
</script>

<template>
    <QueryState :query="projects" skeleton="form">
        <div class="space-y-6">
            <div v-if="reporting" class="card" role="status">
                <ResultNote status="ok" :text="t('setup.arrived')">
                    <p class="text-ink-2">
                        {{
                            t('setup.arrivedText', {
                                project: reporting.projectName,
                                environment: reporting.environmentName,
                            })
                        }}
                    </p>
                    <RouterLink
                        :to="{
                            name: 'environment',
                            params: { workspace: slug || homeWorkspace(), environment: reporting.environmentId },
                        }"
                        class="link mt-2 inline-block"
                        >{{ t('setup.showArrived') }}</RouterLink
                    >
                </ResultNote>
            </div>
            <section v-else-if="project === undefined" class="card">
                <FormSection :title="t('setup.project')" :text="t('setup.projectText')"><ProjectForm /></FormSection>
            </section>
            <section v-else-if="environment === undefined" class="card">
                <FormSection
                    :title="t('setup.environment', { project: project.name })"
                    :text="t('setup.environmentText')"
                >
                    <EnvironmentForm
                        :project="project.slug"
                        :suggested-name="t('setup.production')"
                        @created="keepToken"
                    />
                </FormSection>
            </section>
            <template v-else>
                <ConnectGuide
                    v-if="token"
                    :key="token"
                    :name="`${project.name}, ${environment.environmentName}`"
                    :token="token"
                    :platform="project.platform"
                />
                <section v-else class="card">
                    <FormSection
                        :title="t('connect.title', { name: `${project.name}, ${environment.environmentName}` })"
                    >
                        <p class="max-w-prose">{{ t('setup.tokenGone') }}</p>
                        <ActionButton class="btn" :run="renewToken">{{ t('setup.tokenNew') }}</ActionButton>
                    </FormSection>
                </section>
                <WaitingLine class="card px-5 py-4 text-lg font-semibold" :text="t('setup.waiting')" />
            </template>
            <div class="flex flex-wrap gap-2">
                <StepActions step="application" :is-done="reporting !== undefined" />
            </div>
        </div>
    </QueryState>
</template>

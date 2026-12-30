<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import type { ProblemCounts, ProblemSummary } from '@/api/types';
import StripSheet from '@/components/charts/StripSheet.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PagedState from '@/components/ui/PagedState.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { usePagedList } from '@/composables/usePagedList';
import { POLL, usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, known } = useText();
const route = useRoute();
const { slug, isOwner } = useWorkspace();
const projectSlug = computed(() => String(route.params.project));
const project = usePolling({
    key: () => ['project', projectSlug.value],
    load: (api, signal) => api.project(projectSlug.value, signal),
});
const problems = usePagedList<ProblemSummary, { counts: ProblemCounts }>({
    key: () => ['problems', { project: projectSlug.value }],
    load: (api, cursor, signal) => api.problems({ project: projectSlug.value }, cursor, signal),
    every: POLL.normal,
});
</script>

<template>
    <PageFrame
        :title="project.data.value?.name ?? null"
        :text="
            project.data.value
                ? known(`platform.${project.data.value.platform}`, project.data.value.platform)
                : '\u00a0'
        "
        :crumbs="[{ label: t('nav.projects'), to: { name: 'projects', params: { workspace: slug } } }]"
    >
        <template v-if="isOwner" #actions>
            <RouterLink
                :to="{ name: 'settings-project', params: { workspace: slug, project: projectSlug } }"
                class="btn"
                >{{ t('projects.settings') }}</RouterLink
            >
        </template>
        <div class="space-y-8">
            <QueryState :query="project" skeleton="chart">
                <template #default="{ data }">
                    <p v-if="data.observeOnly" class="mb-6 max-w-prose rounded-md bg-accent-wash px-4 py-3">
                        {{ t('projects.observingText') }}
                    </p>
                    <StripSheet
                        v-if="data.environments.length > 0"
                        :environments="data.environments"
                        :problems="problems.items.value ?? []"
                        :shows-project="false"
                    />
                    <EmptyState v-else :title="t('projects.noEnvironment')" :text="t('projects.noEnvironmentText')" />
                </template>
            </QueryState>
            <section aria-labelledby="problems">
                <h2 id="problems" class="mb-3 text-xl font-semibold">{{ t('projects.problems') }}</h2>
                <PagedState is-part :list="problems" :count="3">
                    <template #default="{ items }"
                        ><ul class="card overflow-clip">
                            <ProblemRow v-for="problem in items" :key="problem.id" :problem="problem" /></ul
                    ></template>
                    <template #empty><EmptyState is-good :title="t('projects.noProblems')" /></template>
                </PagedState>
            </section>
        </div>
    </PageFrame>
</template>

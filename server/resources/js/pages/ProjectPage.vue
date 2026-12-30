<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import type { ProblemCounts, ProblemSummary } from '@/api/types';
import StripSheet from '@/components/charts/StripSheet.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PagedState from '@/components/ui/PagedState.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { usePagedList } from '@/composables/usePagedList';
import { setPageTitle } from '@/composables/usePageTitle';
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

setPageTitle(() => project.data.value?.name ?? t('nav.projects'));
</script>

<template>
    <QueryState :query="project" is-page>
        <template #default="{ data }">
            <div class="page space-y-8 pt-6 pb-14 md:pt-8">
                <PageHead
                    :title="data.name"
                    :crumbs="[{ label: t('nav.projects'), to: { name: 'projects', params: { workspace: slug } } }]"
                >
                    <template #below
                        ><p class="mt-1 text-ink-2">
                            {{ known(`platform.${data.platform}`, data.platform) }}
                        </p></template
                    >
                    <template v-if="isOwner" #actions>
                        <RouterLink
                            :to="{ name: 'settings-project', params: { workspace: slug, project: data.slug } }"
                            class="btn"
                            >{{ t('projects.settings') }}</RouterLink
                        >
                    </template>
                </PageHead>
                <p v-if="data.observeOnly" class="max-w-prose rounded-md bg-accent-wash px-4 py-3">
                    {{ t('projects.observingText') }}
                </p>
                <StripSheet
                    v-if="data.environments.length > 0"
                    :environments="data.environments"
                    :problems="problems.items.value ?? []"
                    :shows-project="false"
                />
                <EmptyState v-else :title="t('projects.noEnvironment')" :text="t('projects.noEnvironmentText')" />
                <section aria-labelledby="problems">
                    <h2 id="problems" class="mb-3 text-xl font-semibold">
                        {{ t('projects.problems') }}
                    </h2>
                    <PagedState :list="problems" :lines="3">
                        <template #default="{ items }"
                            ><ul class="card overflow-clip">
                                <ProblemRow v-for="problem in items" :key="problem.id" :problem="problem" /></ul
                        ></template>
                        <template #empty
                            ><p class="card px-5 py-4 text-ink-2">{{ t('projects.noProblems') }}</p></template
                        >
                    </PagedState>
                </section>
            </div>
        </template>
    </QueryState>
</template>

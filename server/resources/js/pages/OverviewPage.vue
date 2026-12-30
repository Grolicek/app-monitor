<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ProblemSummary } from '@/api/types';
import MetricStrip from '@/components/charts/MetricStrip.vue';
import StripSheet from '@/components/charts/StripSheet.vue';
import MuteDialog from '@/components/problems/MuteDialog.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import Moment from '@/components/ui/Moment.vue';
import PageBody from '@/components/ui/PageBody.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useConnection } from '@/composables/useConnection';
import { setPageTitle } from '@/composables/usePageTitle';
import { POLL, usePolling } from '@/composables/usePolling';
import { useProblemActions } from '@/composables/useProblemActions';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { placeName } from '@/lib/problems';
import { judge, waitingCounts } from '@/lib/verdict';

const { t, counted, format, known } = useText();
const { slug, canAct, isOwner } = useWorkspace();
const { act } = useProblemActions();
const overview = usePolling({ key: ['overview'], load: (api, signal) => api.overview(signal), every: POLL.normal });
const verdict = computed(() => (overview.data.value === undefined ? null : judge(overview.data.value)));
const { isStale, answeredAt } = useConnection();
const isMuteOpen = ref(false);
const mutedProblem = ref<ProblemSummary | null>(null);
const headline = computed(() => {
    const data = overview.data.value;

    if (data === undefined || verdict.value === null) {
        return '';
    }

    const waiting = waitingCounts(data);

    const { tone } = verdict.value;

    if (tone === 'critical') {
        return counted('overview.critical', waiting.critical);
    }

    if (tone === 'warning') {
        return counted('overview.warning', waiting.warning);
    }

    if (isStale.value && answeredAt.value !== null && tone !== 'empty') {
        return t('overview.stale', { time: format.value.clock(answeredAt.value) });
    }

    return t(`overview.${tone}`);
});
const tone = computed(() => {
    const judged = verdict.value?.tone;

    if (judged === 'critical' || judged === 'warning') {
        return judged;
    }

    return judged === 'healthy' && !isStale.value ? 'calm' : 'neutral';
});
const everyoneReports = computed(() => {
    const counts = overview.data.value?.counts;

    return counts === undefined
        ? ''
        : t('overview.reporting', {
              environments: counted('count.environments', counts.environments),
              services: counted('count.services', counts.services),
          });
});

function extentOf(problem: ProblemSummary): string[] {
    return [
        ...(problem.occurrences > 1 ? [counted('count.occurrences', problem.occurrences)] : []),
        ...(problem.affected > 0 ? [counted('count.affected', problem.affected)] : []),
    ];
}

const toneMark = computed(() => (tone.value === 'critical' || tone.value === 'warning' ? tone.value : 'ok'));
const lastDeploy = computed(() => overview.data.value?.releases[0] ?? null);

function openMute(problem: ProblemSummary): void {
    mutedProblem.value = problem;
    isMuteOpen.value = true;
}

setPageTitle(() => t('nav.overview'));
</script>

<template>
    <PageBody>
        <QueryState :query="overview">
            <template #loading>
                <div class="space-y-9">
                    <SkeletonBlock shape="summary" />
                    <SkeletonBlock :count="5" />
                </div>
            </template>
            <template #default="{ data }">
                <div v-if="verdict" class="space-y-9">
                    <section class="verdict" :data-tone="tone" aria-labelledby="verdict">
                        <div class="px-4 pt-6 pb-6 md:px-6 md:pt-8 md:pb-7">
                            <div class="flex items-center gap-3">
                                <StatusMark v-if="tone !== 'neutral'" :status="toneMark" hide-label :size="28" />
                                <h1 id="verdict" class="text-3xl font-semibold tracking-[-0.03em] md:text-4xl">
                                    {{ headline }}
                                </h1>
                            </div>
                            <div
                                v-if="verdict.first"
                                class="mt-6 grid gap-x-12 gap-y-5 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end"
                            >
                                <div class="min-w-0">
                                    <p class="text-ink-2">{{ t('overview.first') }}</p>
                                    <h2 class="mt-1 line-clamp-3 max-w-[60ch] text-2xl font-semibold">
                                        <RouterLink
                                            :to="{
                                                name: 'problem',
                                                params: { workspace: slug, problem: verdict.first.id },
                                            }"
                                            class="no-underline hover:underline"
                                            >{{ verdict.first.title }}</RouterLink
                                        >
                                    </h2>
                                    <p class="mt-1.5 text-ink-2">
                                        <strong class="font-medium text-ink">{{ placeName(verdict.first) }}</strong>,
                                        {{ known(`kind.${verdict.first.kind}`, verdict.first.kind) }}.
                                        {{
                                            [
                                                t('overview.since', { time: format.moment(verdict.first.openedAt) }),
                                                ...extentOf(verdict.first),
                                            ].join(', ')
                                        }}.
                                    </p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <RouterLink
                                        :to="{
                                            name: 'problem',
                                            params: { workspace: slug, problem: verdict.first.id },
                                        }"
                                        class="btn btn-primary"
                                        >{{ t('overview.open') }}</RouterLink
                                    >
                                    <template v-if="canAct">
                                        <ActionButton class="btn" :run="() => act(verdict!.first!.id, 'acknowledge')">
                                            {{ t('problem.acknowledge') }}
                                        </ActionButton>
                                        <button type="button" class="btn" @click="openMute(verdict.first)">
                                            {{ t('problem.mute') }}
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <template v-else-if="verdict.tone === 'empty'">
                                <p class="mt-3 max-w-prose text-lg text-ink-2">
                                    {{ t(isOwner ? 'overview.emptyOwner' : 'overview.emptyMember') }}
                                </p>
                                <RouterLink
                                    v-if="isOwner"
                                    :to="{ name: 'settings-projects', params: { workspace: slug } }"
                                    class="btn btn-primary mt-6"
                                    >{{ t('overview.connect') }}</RouterLink
                                >
                            </template>
                            <p v-else class="mt-2.5 max-w-prose text-lg text-pretty text-ink-2">
                                {{ everyoneReports }}
                                <template v-if="lastDeploy">
                                    {{
                                        t('overview.lastDeploy', {
                                            place: `${lastDeploy.place.projectName} ${lastDeploy.place.environmentName}`,
                                            version: lastDeploy.version,
                                        })
                                    }}
                                    <Moment :at="lastDeploy.deployedAt" />.
                                </template>
                            </p>
                        </div>
                        <MetricStrip
                            v-if="data.environments.length > 0"
                            :environments="data.environments"
                            :counts="data.counts"
                        />
                    </section>

                    <template v-if="verdict.tone !== 'empty'">
                        <section v-if="verdict.rest.length > 0" aria-labelledby="rest">
                            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-4">
                                <h2 id="rest" class="text-xl font-semibold">
                                    {{ t(verdict.first ? 'overview.then' : 'overview.known') }}
                                </h2>
                                <RouterLink :to="{ name: 'problems', params: { workspace: slug } }" class="link">{{
                                    t('overview.allProblems')
                                }}</RouterLink>
                            </div>
                            <ul class="card overflow-clip">
                                <ProblemRow v-for="problem in verdict.rest" :key="problem.id" :problem="problem" />
                            </ul>
                        </section>

                        <section aria-labelledby="strip">
                            <h2 id="strip" class="mb-3 text-xl font-semibold">{{ t('overview.strip') }}</h2>
                            <StripSheet
                                :environments="data.environments"
                                :problems="data.problems"
                                :releases="data.releases"
                            />
                        </section>

                        <section v-if="data.releases.length > 0" aria-labelledby="releases">
                            <h2 id="releases" class="mb-3 text-xl font-semibold">{{ t('overview.releases') }}</h2>
                            <ul class="card-list">
                                <li
                                    v-for="release in data.releases"
                                    :key="`${release.place.environmentId}-${release.version}`"
                                    class="flex flex-wrap items-baseline gap-x-6 border-b border-line py-3"
                                >
                                    <span class="w-full font-medium md:w-64"
                                        >{{ release.place.projectName }}
                                        <span class="font-normal text-ink-2">{{
                                            release.place.environmentName
                                        }}</span></span
                                    >
                                    <span class="min-w-0 flex-1 truncate font-mono text-sm">{{ release.version }}</span>
                                    <span class="text-sm text-ink-2"><Moment :at="release.deployedAt" /></span>
                                </li>
                            </ul>
                        </section>
                    </template>
                    <MuteDialog
                        v-if="mutedProblem"
                        v-model:open="isMuteOpen"
                        :problem-id="mutedProblem.id"
                        :title="mutedProblem.title"
                    />
                </div>
            </template>
        </QueryState>
    </PageBody>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ProblemSummary } from '@/api/types';
import StripSheet from '@/components/charts/StripSheet.vue';
import MuteDialog from '@/components/problems/MuteDialog.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import Moment from '@/components/ui/Moment.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useConnection } from '@/composables/useConnection';
import { setPageTitle } from '@/composables/usePageTitle';
import { POLL, usePolling } from '@/composables/usePolling';
import { useProblemActions } from '@/composables/useProblemActions';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { markOf, placeName } from '@/lib/problems';
import { judge, waitingCounts } from '@/lib/verdict';

const { t, counted, format, known } = useText();
const { slug, canAct, isOwner } = useWorkspace();
const { act, isRunning } = useProblemActions();
const overview = usePolling({ key: ['overview'], load: (api, signal) => api.overview(signal), every: POLL.normal });
const verdict = computed(() => (overview.data.value === undefined ? null : judge(overview.data.value)));
const { isStale, answeredAt } = useConnection();
const isMuteOpen = ref(false);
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
const fieldClass = computed(() => {
    const tone = verdict.value?.tone;

    return tone === 'critical' || tone === 'warning' ? `field-${tone}` : '';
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

const lastDeploy = computed(() => overview.data.value?.releases[0] ?? null);

setPageTitle(() => t('nav.overview'));
</script>

<template>
    <QueryState :query="overview" :lines="8" is-page>
        <template #default="{ data }">
            <section v-if="verdict" :class="fieldClass" aria-labelledby="verdict">
                <div class="page pt-9 pb-8 md:pt-14 md:pb-12">
                    <h1 id="verdict" class="text-3xl font-semibold tracking-[-0.015em] md:text-4xl">{{ headline }}</h1>
                    <template v-if="verdict.first">
                        <div
                            class="mt-7 grid gap-x-12 gap-y-6 border-t border-line pt-6 md:mt-9 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end"
                        >
                            <div class="min-w-0">
                                <p class="flex items-center gap-2.5 text-ink-2">
                                    <StatusMark
                                        :status="markOf(verdict.first)"
                                        :label="t(`severity.${verdict.first.severity}`)"
                                        hide-label
                                    />
                                    {{ t('overview.first') }}
                                </p>
                                <h2 class="mt-2 line-clamp-3 max-w-[46ch] text-xl font-semibold md:text-2xl">
                                    <RouterLink
                                        :to="{
                                            name: 'problem',
                                            params: { workspace: slug, problem: verdict.first.id },
                                        }"
                                        class="no-underline hover:underline"
                                        >{{ verdict.first.title }}</RouterLink
                                    >
                                </h2>
                                <p class="mt-2 text-ink-2">
                                    <strong class="font-semibold text-ink">{{ placeName(verdict.first) }}</strong>,
                                    {{ known(`kind.${verdict.first.kind}`, verdict.first.kind) }}.
                                    {{
                                        [
                                            t('overview.since', { time: format.moment(verdict.first.openedAt) }),
                                            ...extentOf(verdict.first),
                                        ].join(', ')
                                    }}.
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-3">
                                <RouterLink
                                    :to="{ name: 'problem', params: { workspace: slug, problem: verdict.first.id } }"
                                    class="btn btn-primary"
                                    >{{ t('overview.open') }}</RouterLink
                                >
                                <template v-if="canAct">
                                    <button
                                        type="button"
                                        class="btn"
                                        :aria-busy="isRunning"
                                        @click="act(verdict.first.id, 'acknowledge')"
                                    >
                                        {{ t('problem.acknowledge') }}
                                    </button>
                                    <button type="button" class="btn" @click="isMuteOpen = true">
                                        {{ t('problem.mute') }}
                                    </button>
                                </template>
                            </div>
                        </div>
                        <MuteDialog
                            v-model:open="isMuteOpen"
                            :problem-id="verdict.first.id"
                            :title="verdict.first.title"
                        />
                    </template>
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
                    <p v-else class="mt-3 max-w-prose text-lg text-pretty text-ink-2">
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
            </section>

            <div
                v-if="verdict && verdict.tone !== 'empty'"
                class="page space-y-12 pb-16"
                :class="fieldClass === '' ? 'pt-0' : 'pt-10'"
            >
                <section v-if="verdict.rest.length > 0" aria-labelledby="rest">
                    <div class="flex flex-wrap items-baseline justify-between gap-4 border-b border-line-strong pb-2.5">
                        <h2 id="rest" class="text-xl font-semibold">
                            {{ t(verdict.first ? 'overview.then' : 'overview.known') }}
                        </h2>
                        <RouterLink :to="{ name: 'problems', params: { workspace: slug } }" class="link">{{
                            t('overview.allProblems')
                        }}</RouterLink>
                    </div>
                    <ul>
                        <ProblemRow v-for="problem in verdict.rest" :key="problem.id" :problem="problem" />
                    </ul>
                </section>

                <section aria-labelledby="strip">
                    <h2 id="strip" class="mb-4 text-xl font-semibold">{{ t('overview.strip') }}</h2>
                    <StripSheet :environments="data.environments" :problems="data.problems" :releases="data.releases" />
                </section>

                <section v-if="data.releases.length > 0" aria-labelledby="releases">
                    <h2 id="releases" class="border-b border-line-strong pb-2.5 text-xl font-semibold">
                        {{ t('overview.releases') }}
                    </h2>
                    <ul>
                        <li
                            v-for="release in data.releases"
                            :key="`${release.place.environmentId}-${release.version}`"
                            class="flex flex-wrap items-baseline gap-x-6 border-b border-line py-3"
                        >
                            <span class="w-full font-semibold md:w-64"
                                >{{ release.place.projectName }} {{ release.place.environmentName }}</span
                            >
                            <span class="min-w-0 flex-1 truncate">{{ release.version }}</span>
                            <span class="text-sm text-ink-2"><Moment :at="release.deployedAt" /></span>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </QueryState>
</template>

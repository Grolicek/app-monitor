<script setup lang="ts">
import { computed } from 'vue';
import type { ProblemSummary } from '@/api/types';
import Moment from '@/components/ui/Moment.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { markOf, placeName } from '@/lib/problems';

const props = defineProps<{ problem: ProblemSummary }>();
const { t, counted, known } = useText();
const { slug } = useWorkspace();
const markLabel = computed(() => `${t(`severity.${props.problem.severity}`)}, ${t(`state.${props.problem.state}`)}`);
const stateNote = computed(() => {
    const { state, owner } = props.problem;

    if (owner !== null && state !== 'resolved') {
        return t('problem.ownedBy', { name: owner.name });
    }

    return state === 'open' ? null : t(`state.${state}`);
});
</script>

<template>
    <li
        class="relative grid grid-cols-[1.25rem_minmax(0,1fr)] gap-x-3 border-b border-line px-4 py-3 transition-colors last:border-b-0 hover:bg-sunken/55 md:grid-cols-[1.25rem_minmax(0,1fr)_8.5rem_7rem] md:gap-x-4 md:px-5"
    >
        <StatusMark :status="markOf(problem)" :label="markLabel" hide-label class="mt-0.5 self-start" />
        <div class="min-w-0">
            <RouterLink
                :to="{ name: 'problem', params: { workspace: slug, problem: problem.id } }"
                :data-problem="problem.id"
                class="line-clamp-2 font-medium no-underline after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:rounded-sm focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-focus"
                >{{ problem.title }}</RouterLink
            >
            <p class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-ink-2">
                <span>{{ placeName(problem) }}</span>
                <span>{{ problem.service?.name ?? known(`kind.${problem.kind}`, problem.kind) }}</span>
                <span v-if="stateNote">{{ stateNote }}</span>
                <span v-if="problem.regressions > 0">{{ t('problem.returned') }}</span>
                <span v-if="problem.affected > 0">{{ counted('count.affected', problem.affected) }}</span>
                <a
                    v-if="problem.issue"
                    :href="problem.issue.url"
                    class="link relative"
                    target="_blank"
                    rel="noreferrer"
                    >{{ t('problem.issueNumber', { id: problem.issue.externalId }) }}</a
                >
            </p>
        </div>
        <p class="col-start-2 mt-0.5 flex gap-x-3 text-sm text-ink-2 md:col-start-auto md:mt-0 md:justify-end">
            <span v-if="problem.occurrences > 1">{{ counted('count.occurrences', problem.occurrences) }}</span>
            <span class="md:hidden"><Moment :at="problem.lastSeenAt" /></span>
        </p>
        <p class="hidden text-right text-sm text-ink-2 md:block"><Moment :at="problem.lastSeenAt" /></p>
    </li>
</template>

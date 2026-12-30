<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { ProblemDetail } from '@/api/types';
import OccurrenceChart from '@/components/charts/OccurrenceChart.vue';
import ActivityList from '@/components/problems/ActivityList.vue';
import CommentForm from '@/components/problems/CommentForm.vue';
import OccurrenceList from '@/components/problems/OccurrenceList.vue';
import MuteDialog from '@/components/problems/MuteDialog.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import TraceView from '@/components/problems/TraceView.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import ActionMenu, { type MenuEntry } from '@/components/ui/ActionMenu.vue';
import FactList from '@/components/ui/FactList.vue';
import Moment from '@/components/ui/Moment.vue';
import PagedState from '@/components/ui/PagedState.vue';
import PageBody from '@/components/ui/PageBody.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useHotkeys, type Hotkey } from '@/composables/useHotkeys';
import { usePagedList } from '@/composables/usePagedList';
import { setPageTitle } from '@/composables/usePageTitle';
import { POLL, usePolling } from '@/composables/usePolling';
import { useProblemActions } from '@/composables/useProblemActions';
import { useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { markOf, placeName } from '@/lib/problems';

const { t, format, counted, known } = useText();
const route = useRoute();
const router = useRouter();
const { slug } = useWorkspace();
const { user } = useSession();
const { act, assign } = useProblemActions();
const id = computed(() => Number(route.params.problem));
const query = usePolling({
    key: () => ['problem', id.value],
    load: (api, signal) => api.problem(id.value, signal),
    every: POLL.fast,
});
const events = usePagedList({
    key: () => ['problem-events', id.value],
    load: (api, cursor, signal) => api.problemEvents(id.value, cursor, signal),
    every: false,
});
const problem = computed(() => query.data.value);
const members = usePolling({
    key: ['members'],
    load: (api, signal) => api.members(signal),
    every: false,
    enabled: () => problem.value?.can.act === true,
});
const isMuteOpen = ref(false);
const showsAllEvents = ref(false);
const isUrgent = computed(() => problem.value?.state === 'open');
const tone = computed(() => (problem.value !== undefined && isUrgent.value ? problem.value.severity : 'neutral'));
const backTo = computed(() => {
    const previous = window.history.state?.back;

    return typeof previous === 'string' && previous.startsWith(`/${slug.value}/problems?`)
        ? previous
        : { name: 'problems', params: { workspace: slug.value } };
});
const people = computed(() => {
    const known = (members.data.value ?? [])
        .filter((member) => member.isPending !== true && !member.isBlocked)
        .map((member) => member.user);

    return known.length === 0 && user.value !== null ? [user.value] : known;
});
const assignEntries = computed<MenuEntry[]>(() => [
    ...people.value.map((person) => ({
        key: String(person.id),
        label: person.id === user.value?.id ? t('problem.assignMe', { name: person.name }) : person.name,
        isCurrent: problem.value?.owner?.id === person.id,
        select: () => void assign(id.value, person.id),
    })),
    ...(problem.value?.owner === null
        ? []
        : [{ key: 'nobody', label: t('problem.assignNobody'), select: () => void assign(id.value, null) }]),
]);

function facts(detail: ProblemDetail) {
    return [
        {
            label: t('fact.where'),
            value: placeName(detail),
            to: { name: 'environment', params: { workspace: slug.value, environment: detail.place.environmentId } },
        },
        { label: t('fact.service'), value: detail.service?.name },
        { label: t('fact.kind'), value: known(`kind.${detail.kind}`, detail.kind) },
        { label: t('fact.occurrences'), value: format.value.number(detail.occurrences) },
        { label: t('fact.firstSeen'), value: format.value.moment(detail.firstSeenAt) },
        { label: t('fact.lastSeen'), value: format.value.moment(detail.lastSeenAt) },
        {
            label: t('fact.returned'),
            value: detail.regressions > 0 ? counted('count.times', detail.regressions) : null,
        },
        { label: t('fact.release'), value: detail.release },
        { label: t('fact.owner'), value: detail.owner?.name ?? t('problem.nobody') },
        {
            label: t('fact.issue'),
            value:
                detail.issue === null
                    ? null
                    : t(detail.issue.isOpen ? 'problem.issueOpen' : 'problem.issueClosed', {
                          id: detail.issue.externalId,
                      }),
            href: detail.issue?.url,
        },
        ...(detail.context.facts ?? []),
    ];
}

function mutedText(detail: ProblemDetail): string {
    return detail.mutedUntil === null
        ? t('problem.mutedOpenEnded')
        : t('problem.mutedUntil', { time: format.value.moment(detail.mutedUntil) });
}

useHotkeys(() => {
    const state = problem.value?.state;
    const hotkeys: Record<string, Hotkey> = {};

    if (problem.value?.can.act !== true) {
        return hotkeys;
    }

    if (state === 'open') {
        hotkeys.a = { text: 'acknowledge', run: () => void act(id.value, 'acknowledge') };
    }

    if (state === 'open' || state === 'acknowledged') {
        hotkeys.m = {
            text: 'mute',
            run: () => {
                isMuteOpen.value = true;
            },
        };
    }

    if (state !== 'resolved') {
        hotkeys.r = { text: 'resolve', run: () => void act(id.value, 'resolve') };
    }

    return hotkeys;
});
setPageTitle(() => problem.value?.title ?? t('nav.problems'));

function goBack(): void {
    void router.push(backTo.value);
}
</script>

<template>
    <PageBody>
        <a
            :href="`/${slug}/problems`"
            class="inline-flex min-h-8 items-center gap-2 text-ink-2 no-underline hover:text-ink hover:underline"
            @click.prevent="goBack"
        >
            <ArrowLeft :size="16" aria-hidden="true" />{{ t('nav.problems') }}
        </a>
        <QueryState :query="query" class="mt-2">
            <template #loading>
                <div class="space-y-9">
                    <SkeletonBlock shape="summary" />
                    <SkeletonBlock shape="chart" />
                </div>
            </template>
            <template #default="{ data }">
                <header class="verdict px-4 py-5 md:px-6 md:py-6" :data-tone="tone">
                    <p class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <StatusMark
                            :status="markOf(data)"
                            :label="t(`severity.${data.severity}`)"
                            class="font-semibold"
                        />
                        <span class="text-ink-2">
                            <template v-if="data.state === 'muted'">{{ mutedText(data) }}</template>
                            <template v-else-if="data.state === 'resolved'"
                                >{{ t('problem.resolvedAt') }} <Moment v-if="data.resolvedAt" :at="data.resolvedAt"
                            /></template>
                            <template v-else-if="data.state === 'acknowledged'">{{
                                data.owner ? t('problem.handledBy', { name: data.owner.name }) : t('state.acknowledged')
                            }}</template>
                            <template v-else>{{ t('problem.openSince') }} <Moment :at="data.openedAt" /></template>
                        </span>
                    </p>
                    <h1 class="mt-2 max-w-[52ch] text-xl font-semibold text-pretty md:text-2xl">{{ data.title }}</h1>
                    <p class="mt-2 text-ink-2">
                        <strong class="font-semibold text-ink">{{ placeName(data) }}</strong>,
                        {{ data.service?.name ?? known(`kind.${data.kind}`, data.kind) }}
                    </p>
                    <div v-if="data.can.act || data.issue" class="mt-5 flex flex-wrap gap-2">
                        <template v-if="data.can.act">
                            <ActionButton
                                v-if="data.state === 'open'"
                                class="btn btn-primary"
                                :run="() => act(data.id, 'acknowledge')"
                            >
                                {{ t('problem.acknowledge') }}
                            </ActionButton>
                            <ActionButton
                                v-if="data.state === 'resolved'"
                                class="btn btn-primary"
                                :run="() => act(data.id, 'reopen')"
                            >
                                {{ t('problem.reopen') }}
                            </ActionButton>
                            <ActionButton
                                v-else
                                class="btn"
                                :class="data.state === 'open' ? undefined : 'btn-primary'"
                                :run="() => act(data.id, 'resolve')"
                            >
                                {{ t('problem.resolve') }}
                            </ActionButton>
                            <ActionButton v-if="data.state === 'muted'" class="btn" :run="() => act(data.id, 'unmute')">
                                {{ t('problem.unmute') }}
                            </ActionButton>
                            <button
                                v-else-if="data.state !== 'resolved'"
                                type="button"
                                class="btn"
                                @click="isMuteOpen = true"
                            >
                                {{ t('problem.mute') }}
                            </button>
                            <ActionMenu :entries="assignEntries">{{
                                data.owner ? t('problem.reassign') : t('problem.assign')
                            }}</ActionMenu>
                        </template>
                        <a v-if="data.issue" :href="data.issue.url" class="btn" target="_blank" rel="noreferrer">{{
                            t('problem.openIssue', { id: data.issue.externalId })
                        }}</a>
                        <ActionButton v-else-if="data.can.createIssue" class="btn" :run="() => act(data.id, 'issue')">
                            {{ t('problem.createIssue') }}
                        </ActionButton>
                        <ActionButton v-if="data.can.proposeFix" class="btn" :run="() => act(data.id, 'fix')">
                            {{ t('problem.proposeFix') }}
                        </ActionButton>
                    </div>
                </header>
                <div class="grid gap-x-8 gap-y-9 pt-8 lg:grid-cols-[minmax(0,1fr)_19rem]">
                    <div class="min-w-0 space-y-9">
                        <RouterLink
                            v-if="data.parent"
                            :to="{ name: 'problem', params: { workspace: slug, problem: data.parent.id } }"
                            class="link"
                            >{{ t('problem.causedBy', { title: data.parent.title }) }}</RouterLink
                        >
                        <section v-if="data.context.message" aria-labelledby="message">
                            <h2 id="message" class="text-xl font-semibold">{{ t('problem.message') }}</h2>
                            <p
                                class="card mt-3 px-4 py-3.5 font-mono text-sm leading-6 break-words whitespace-pre-wrap md:px-5"
                            >
                                <span v-if="data.context.exceptionClass" class="block text-ink-2">{{
                                    data.context.exceptionClass
                                }}</span>{{ data.context.message }}
                            </p>
                        </section>
                        <section v-if="data.histogram.some((slot) => slot.count > 0)" aria-labelledby="histogram">
                            <h2 id="histogram" class="mb-3 text-xl font-semibold">{{ t('problem.histogram') }}</h2>
                            <OccurrenceChart
                                class="card px-4 py-4 md:px-5"
                                :histogram="data.histogram"
                                :severity="data.severity"
                            />
                        </section>
                        <TraceView
                            v-if="data.context.trace && data.context.trace.length > 0"
                            :trace="data.context.trace"
                            :heading="data.title"
                        />
                        <section v-if="data.children.length > 0" aria-labelledby="children">
                            <h2 id="children" class="text-xl font-semibold">{{ t('problem.children') }}</h2>
                            <p class="mb-3 max-w-prose text-ink-2">{{ t('problem.childrenText') }}</p>
                            <ul class="card overflow-clip">
                                <ProblemRow v-for="child in data.children" :key="child.id" :problem="child" />
                            </ul>
                        </section>
                        <section aria-labelledby="history">
                            <h2 id="history" class="mb-3 text-xl font-semibold">{{ t('problem.history') }}</h2>
                            <ActivityList :activities="data.activities" />
                            <CommentForm v-if="data.can.act" class="mt-6" :problem-id="data.id" />
                        </section>
                        <section aria-labelledby="events">
                            <h2 id="events" class="mb-3 text-xl font-semibold">{{ t('problem.events') }}</h2>
                            <PagedState
                                is-part
                                :list="events"
                                :count="3"
                                :hides-more="!showsAllEvents && (events.items.value?.length ?? 0) > 8"
                            >
                                <template #default="{ items }"
                                    ><OccurrenceList v-model:shows-all="showsAllEvents" :events="items"
                                /></template>
                                <template #empty
                                    ><p class="card px-5 py-4 text-ink-2">
                                        {{ t('problem.noEvents') }}
                                    </p></template
                                >
                            </PagedState>
                        </section>
                    </div>
                    <aside :aria-label="t('fact.title')"><FactList :facts="facts(data)" /></aside>
                </div>
                <MuteDialog v-model:open="isMuteOpen" :problem-id="data.id" :title="data.title" />
            </template>
        </QueryState>
    </PageBody>
</template>

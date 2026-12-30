<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { ProblemFilters } from '@/api/endpoints';
import type { ProblemCounts, ProblemSummary } from '@/api/types';
import MuteDialog from '@/components/problems/MuteDialog.vue';
import ProblemRow from '@/components/problems/ProblemRow.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterSelect from '@/components/ui/FilterSelect.vue';
import PagedState from '@/components/ui/PagedState.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SectionNav from '@/components/ui/SectionNav.vue';
import { useHotkeys, type Hotkey } from '@/composables/useHotkeys';
import { usePagedList } from '@/composables/usePagedList';
import { setPageTitle } from '@/composables/usePageTitle';
import { POLL, usePolling } from '@/composables/usePolling';
import { useProblemActions } from '@/composables/useProblemActions';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { changeFilter, countNarrowing, PROBLEM_KINDS, readFilters } from '@/lib/filters';

const { t, counted, format } = useText();
const route = useRoute();
const router = useRouter();
const { canAct } = useWorkspace();
const { act } = useProblemActions();
const filters = computed(() => readFilters(route.query));
const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: POLL.slow });
const problems = usePagedList<ProblemSummary, { counts: ProblemCounts }>({
    key: () => ['problems', filters.value],
    load: (api, cursor, signal) => api.problems(filters.value, cursor, signal),
    every: POLL.normal,
});
const list = ref<HTMLElement>();
const searchField = ref<InstanceType<typeof SearchField>>();
const mutedProblem = ref<ProblemSummary | null>(null);
const isMuteOpen = ref(false);
const narrowing = computed(() => countNarrowing(filters.value));

const states = computed(() =>
    ['', 'acknowledged', 'muted', 'resolved', 'all'].map((state) => {
        const count = state === '' ? problems.meta.value?.counts.unresolved : undefined;

        return {
            key: state,
            label: t(`problems.state.${state === '' ? 'unresolved' : state}`),
            to: { query: changeFilter(route.query, 'state', state) },
            isCurrent: (filters.value.state ?? '') === state,
            count: count === undefined ? undefined : format.value.number(count),
        };
    }),
);
const severityOptions = computed(() => [
    { value: '', label: t('filter.any') },
    { value: 'critical', label: t('severity.critical') },
    { value: 'warning', label: t('severity.warning') },
]);
const kindOptions = computed(() => [
    { value: '', label: t('filter.any') },
    ...PROBLEM_KINDS.map((kind) => ({ value: kind, label: t(`kind.${kind}`) })),
]);
const projectOptions = computed(() => [
    { value: '', label: t('filter.allProjects') },
    ...(projects.data.value ?? []).map((project) => ({ value: project.slug, label: project.name })),
]);
const ownerOptions = computed(() => [
    { value: '', label: t('filter.anyone') },
    { value: 'me', label: t('filter.me') },
]);

function set(name: keyof ProblemFilters, value: string): void {
    void router.replace({ query: changeFilter(route.query, name, value) });
}

function clearNarrowing(): void {
    void router.replace({ query: filters.value.state === undefined ? {} : { state: filters.value.state } });
}

function rowLinks(): HTMLElement[] {
    return [...(list.value?.querySelectorAll<HTMLElement>('[data-problem]') ?? [])];
}

function focusedIndex(): number {
    return rowLinks().indexOf(document.activeElement as HTMLElement);
}

function moveFocus(step: number): void {
    const links = rowLinks();
    const current = focusedIndex();
    const target = current === -1 ? (step > 0 ? 0 : links.length - 1) : current + step;
    const link = links[Math.min(links.length - 1, Math.max(0, target))];
    link?.focus();
    link?.scrollIntoView({ block: 'nearest' });
}

function focusedProblem(): ProblemSummary | null {
    const id = Number(rowLinks()[focusedIndex()]?.dataset.problem);

    return problems.items.value?.find((problem) => problem.id === id) ?? null;
}

async function actOnFocused(action: 'acknowledge' | 'resolve'): Promise<void> {
    const problem = focusedProblem();
    const index = focusedIndex();

    if (problem === null || !canAct.value) {
        return;
    }

    if (await act(problem.id, action)) {
        await nextTick();
        const links = rowLinks();
        (document.activeElement === document.body ? links[Math.min(index, links.length - 1)] : null)?.focus();
    }
}

function muteFocused(): void {
    mutedProblem.value = focusedProblem();
    isMuteOpen.value = mutedProblem.value !== null && canAct.value;
}

useHotkeys(() => {
    const search: Record<string, Hotkey> = {
        '/': { text: 'search', run: () => searchField.value?.focus() },
    };

    if ((problems.items.value ?? []).length === 0) {
        return search;
    }

    const moving: Record<string, Hotkey> = {
        j: { text: 'next', run: () => moveFocus(1) },
        k: { text: 'previous', run: () => moveFocus(-1) },
        enter: { text: 'open' },
    };
    const acting: Record<string, Hotkey> = {
        a: { text: 'acknowledge', run: () => void actOnFocused('acknowledge') },
        m: { text: 'mute', run: muteFocused },
        r: { text: 'resolve', run: () => void actOnFocused('resolve') },
    };

    return { ...moving, ...(canAct.value ? acting : {}), ...search };
});
setPageTitle(() => t('nav.problems'));
</script>

<template>
    <div class="page pt-6 pb-14 md:pt-8">
        <h1 class="text-3xl font-semibold tracking-[-0.025em]">{{ t('nav.problems') }}</h1>
        <SectionNav class="mt-6" :links="states" :label="t('problems.states')" />
        <div role="search" class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-[minmax(0,2fr)_repeat(4,minmax(0,1fr))]">
            <SearchField
                ref="searchField"
                class="col-span-2 lg:col-span-1"
                :label="t('problems.search')"
                :model-value="filters.search ?? ''"
                @update:model-value="set('search', $event)"
            />
            <FilterSelect
                :label="t('filter.severity')"
                :options="severityOptions"
                :model-value="filters.severity ?? ''"
                @update:model-value="set('severity', $event)"
            />
            <FilterSelect
                :label="t('filter.kind')"
                :options="kindOptions"
                :model-value="filters.kind ?? ''"
                @update:model-value="set('kind', $event)"
            />
            <FilterSelect
                :label="t('filter.project')"
                :options="projectOptions"
                :model-value="filters.project ?? ''"
                @update:model-value="set('project', $event)"
            />
            <FilterSelect
                :label="t('filter.owner')"
                :options="ownerOptions"
                :model-value="filters.owner ?? ''"
                @update:model-value="set('owner', $event)"
            />
        </div>
        <p class="mt-4 flex min-h-6 flex-wrap gap-x-4 text-sm text-ink-2">
            <span role="status">{{
                problems.items.value
                    ? counted(
                          problems.hasMore.value ? 'problems.shownMore' : 'problems.shown',
                          problems.items.value.length,
                      )
                    : ''
            }}</span>
            <button v-if="narrowing > 0" type="button" class="link" @click="clearNarrowing">
                {{ t('filter.clear') }}
            </button>
        </p>
        <div ref="list" class="mt-2">
            <PagedState :list="problems">
                <template #default="{ items }">
                    <ul class="card overflow-clip">
                        <ProblemRow v-for="problem in items" :key="problem.id" :problem="problem" />
                    </ul>
                </template>
                <template #empty>
                    <EmptyState v-if="narrowing > 0" :title="t('problems.noMatch')" :text="t('problems.noMatchText')">
                        <button type="button" class="btn" @click="clearNarrowing">{{ t('filter.clear') }}</button>
                    </EmptyState>
                    <EmptyState
                        v-else
                        :title="t(`problems.none.${filters.state ?? 'unresolved'}`)"
                        :text="t('problems.noneText')"
                    />
                </template>
            </PagedState>
        </div>
        <MuteDialog
            v-if="mutedProblem"
            v-model:open="isMuteOpen"
            :problem-id="mutedProblem.id"
            :title="mutedProblem.title"
        />
    </div>
</template>

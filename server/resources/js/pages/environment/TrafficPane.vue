<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { GroupSort, MetricType } from '@/api/types';
import RecordingChart from '@/components/charts/RecordingChart.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterSelect from '@/components/ui/FilterSelect.vue';
import PagedState from '@/components/ui/PagedState.vue';
import QueryState from '@/components/ui/QueryState.vue';
import RangePicker from '@/components/ui/RangePicker.vue';
import SearchField from '@/components/ui/SearchField.vue';
import { useEnvironment, useRange } from '@/composables/useEnvironment';
import { usePagedList } from '@/composables/usePagedList';
import { POLL, usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const props = defineProps<{ type: MetricType; words: 'requests' | 'jobs' }>();
const SORTS: GroupSort[] = ['count', 'failures', 'p95'];
const { t, format } = useText();
const route = useRoute();
const router = useRouter();
const { slug } = useWorkspace();
const { id } = useEnvironment();
const { range } = useRange();
const group = computed(() => (typeof route.query.group === 'string' ? route.query.group : null));
const sort = computed<GroupSort>(() => SORTS.find((entry) => entry === route.query.sort) ?? 'count');
const search = computed(() => (typeof route.query.search === 'string' ? route.query.search : ''));
const metrics = usePolling({
    key: () => ['metrics', id.value, props.type, range.value, group.value],
    load: (api, signal) => api.metrics(id.value, { type: props.type, range: range.value, group: group.value }, signal),
    every: POLL.normal,
    keepPrevious: true,
});
const groups = usePagedList({
    key: () => ['groups', id.value, props.type, range.value, sort.value, search.value],
    load: (api, cursor, signal) =>
        api.groups(
            id.value,
            { type: props.type, range: range.value, sort: sort.value, search: search.value, cursor },
            signal,
        ),
    every: POLL.normal,
});
const chosen = computed(() => groups.items.value?.find((entry) => entry.groupHash === group.value) ?? null);
const sortOptions = computed(() => SORTS.map((value) => ({ value, label: t(`groups.sort.${value}`) })));

function set(name: string, value: string | null): void {
    void router.replace({ query: { ...route.query, [name]: value === null || value === '' ? undefined : value } });
}

function eventsOf(hash: string) {
    return {
        name: 'environment-events',
        params: { workspace: slug.value, environment: id.value },
        query: { type: props.type, group: hash },
    };
}
</script>

<template>
    <div class="space-y-9">
        <section :aria-label="t(`groups.${words}.chart`)">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
                <RangePicker />
                <p v-if="group" class="flex min-w-0 flex-wrap items-center gap-x-4">
                    <strong class="min-w-0 font-mono text-sm font-semibold break-all">{{
                        chosen?.name ?? t('groups.chosen')
                    }}</strong>
                    <button type="button" class="link" @click="set('group', null)">{{ t('groups.showAll') }}</button>
                </p>
            </div>
            <QueryState :query="metrics" skeleton="chart">
                <template #default="{ data }">
                    <EmptyState
                        v-if="data.totals.count === 0"
                        :title="t(`groups.${words}.none`)"
                        :text="t(`groups.${words}.noneText`)"
                    />
                    <RecordingChart
                        v-else
                        class="card px-4 py-4 md:px-6 md:py-5"
                        :series="data"
                        :range="range"
                        :handled-label="t(`groups.${words}.handled`)"
                    />
                </template>
            </QueryState>
        </section>
        <section aria-labelledby="groups">
            <h2 id="groups" class="text-xl font-semibold">{{ t(`groups.${words}.title`) }}</h2>
            <div role="search" class="mt-3 grid max-w-xl grid-cols-2 gap-3">
                <SearchField
                    :label="t(`groups.${words}.search`)"
                    :model-value="search"
                    @update:model-value="set('search', $event)"
                />
                <FilterSelect
                    :label="t('groups.sortBy')"
                    :options="sortOptions"
                    :model-value="sort"
                    @update:model-value="set('sort', $event === 'count' ? null : $event)"
                />
            </div>
            <PagedState is-part :list="groups" class="mt-4" skeleton="table" :columns="6">
                <template #default="{ items }">
                    <div class="data-table-stack">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ t(`groups.${words}.name`) }}</th>
                                    <th scope="col" class="num">{{ t(`groups.${words}.handled`) }}</th>
                                    <th scope="col" class="num">{{ t('chart.failed') }}</th>
                                    <th scope="col" class="num">{{ t('chart.average') }}</th>
                                    <th scope="col" class="num">{{ t('chart.p95') }}</th>
                                    <th scope="col" class="num">{{ t('groups.events') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="entry in items"
                                    :key="entry.groupHash"
                                    :class="entry.groupHash === group ? 'bg-sunken' : undefined"
                                >
                                    <td class="md:w-1/2 md:max-w-0">
                                        <button
                                            type="button"
                                            class="line-clamp-2 min-w-0 text-left font-mono text-sm break-all hover:underline"
                                            :aria-pressed="entry.groupHash === group"
                                            @click="set('group', entry.groupHash === group ? null : entry.groupHash)"
                                        >
                                            {{ entry.name }}
                                        </button>
                                    </td>
                                    <td :data-label="t(`groups.${words}.handled`)" class="num">
                                        {{ format.number(entry.count) }}
                                    </td>
                                    <td
                                        :data-label="t('chart.failed')"
                                        class="num"
                                        :class="entry.failures > 0 ? 'font-semibold text-critical' : 'text-ink-2'"
                                    >
                                        {{ format.number(entry.failures) }}
                                    </td>
                                    <td :data-label="t('chart.average')" class="num">
                                        {{
                                            entry.averageMs === null
                                                ? t('common.noData')
                                                : format.duration(entry.averageMs)
                                        }}
                                    </td>
                                    <td :data-label="t('chart.p95')" class="num">
                                        {{ entry.p95 === null ? t('common.noData') : format.duration(entry.p95) }}
                                    </td>
                                    <td class="num">
                                        <RouterLink :to="eventsOf(entry.groupHash)" class="link"
                                            >{{ t('groups.events')
                                            }}<span class="sr-only"> {{ entry.name }}</span></RouterLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <template #empty>
                    <p class="card px-5 py-4 text-ink-2">
                        {{ search === '' ? t(`groups.${words}.none`) : t('groups.noMatch') }}
                    </p>
                </template>
            </PagedState>
        </section>
    </div>
</template>

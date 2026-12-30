<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import type { EventDetail, TraceFrame } from '@/api/types';
import EventTable from '@/components/EventTable.vue';
import TraceView from '@/components/problems/TraceView.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FactList from '@/components/ui/FactList.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { payloadFacts, readTrace } from '@/lib/payload';

const { t, format, known } = useText();
const route = useRoute();
const { slug } = useWorkspace();
const id = computed(() => String(route.params.event));
const query = usePolling({
    key: () => ['event', id.value],
    load: (api, signal) => api.event(id.value, signal),
    every: false,
});

function facts(event: EventDetail) {
    return [
        { label: t('event.type'), value: known(`eventType.${event.type}`, event.type) },
        {
            label: t('event.status'),
            value:
                event.statusCode === null
                    ? event.status === null
                        ? null
                        : known(`eventStatus.${event.status}`, event.status)
                    : String(event.statusCode),
        },
        {
            label: t('event.duration'),
            value: event.durationMs === null ? null : format.value.duration(event.durationMs),
        },
        { label: t('event.time'), value: format.value.complete(event.occurredAt) },
        { label: t('event.host'), value: event.host },
        { label: t('fact.release'), value: event.release },
    ];
}

function traceOf(event: EventDetail): TraceFrame[] {
    return readTrace(event.payload);
}

setPageTitle(() => query.data.value?.name ?? t('event.title'));
</script>

<template>
    <QueryState :query="query" is-page>
        <template #default="{ data }">
            <div class="page pt-9 pb-16 md:pt-12">
                <PageHead :title="known(`eventType.${data.type}`, data.type)" />
                <p class="mt-2 max-w-prose font-mono break-words">{{ data.name }}</p>
                <div class="mt-9 grid gap-x-14 gap-y-10 lg:grid-cols-[minmax(0,1fr)_21rem]">
                    <div class="min-w-0 space-y-11">
                        <TraceView v-if="traceOf(data).length > 0" :trace="traceOf(data)" :heading="data.name" />
                        <section aria-labelledby="payload">
                            <h2 id="payload" class="mb-3 text-xl font-semibold">{{ t('event.payload') }}</h2>
                            <dl v-if="payloadFacts(data.payload).length > 0" class="border-t border-line-strong">
                                <div
                                    v-for="fact in payloadFacts(data.payload)"
                                    :key="fact.label"
                                    class="grid gap-x-6 border-b border-line py-2.5 sm:grid-cols-[13rem_minmax(0,1fr)]"
                                >
                                    <dt class="text-sm text-ink-2">{{ fact.label }}</dt>
                                    <dd class="font-mono text-sm break-words whitespace-pre-wrap">{{ fact.value }}</dd>
                                </div>
                            </dl>
                            <p v-else class="border-t border-line-strong py-4 text-ink-2">{{ t('event.noPayload') }}</p>
                        </section>
                        <section v-if="data.related.length > 0" aria-labelledby="related">
                            <h2 id="related" class="text-xl font-semibold">{{ t('event.related') }}</h2>
                            <p class="mb-3 text-ink-2">{{ t('event.relatedText') }}</p>
                            <EventTable :events="data.related" shows-type />
                        </section>
                    </div>
                    <aside :aria-label="t('fact.title')" class="order-first space-y-6 lg:order-none">
                        <FactList :facts="facts(data)" />
                        <CopyValue v-if="data.traceId" :label="t('event.trace')" :value="data.traceId" />
                        <RouterLink :to="{ name: 'problems', params: { workspace: slug } }" class="link">{{
                            t('overview.allProblems')
                        }}</RouterLink>
                    </aside>
                </div>
            </div>
        </template>
    </QueryState>
</template>

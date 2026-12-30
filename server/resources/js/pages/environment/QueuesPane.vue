<script setup lang="ts">
import QueueTrace from '@/components/charts/QueueTrace.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { POLL, usePolling } from '@/composables/usePolling';
import { useText } from '@/i18n';

const { t, format } = useText();
const { id } = useEnvironment();
const queues = usePolling({
    key: () => ['queues', id.value],
    load: (api, signal) => api.queues(id.value, signal),
    every: POLL.fast,
});
const isTroubled = (status: string): boolean => status === 'critical' || status === 'silent';
</script>

<template>
    <QueryState :query="queues" skeleton="table" :count="3" :columns="7">
        <template #default="{ data }">
            <EmptyState v-if="data.length === 0" :title="t('queue.none')" :text="t('queue.noneText')" />
            <div v-else class="data-table-stack">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('queue.name') }}</th>
                            <th scope="col">{{ t('queue.trace') }}</th>
                            <th scope="col" class="num">{{ t('queue.waiting') }}</th>
                            <th scope="col" class="num">{{ t('queue.oldest') }}</th>
                            <th scope="col" class="num">{{ t('queue.reserved') }}</th>
                            <th scope="col" class="num">{{ t('queue.delayed') }}</th>
                            <th scope="col" class="num">{{ t('queue.failures') }}</th>
                            <th scope="col" class="num">{{ t('queue.measured') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="queue in data" :key="queue.id">
                            <td>
                                <span class="flex items-start gap-2.5">
                                    <StatusMark :status="queue.status" hide-label class="mt-1" />
                                    <span
                                        ><strong class="font-semibold">{{ queue.name }}</strong
                                        ><span class="block text-sm text-ink-2">{{ queue.connection }}</span></span
                                    >
                                </span>
                            </td>
                            <td class="md:w-1/4">
                                <QueueTrace
                                    class="min-w-0 flex-1"
                                    :samples="queue.samples"
                                    :is-troubled="isTroubled(queue.status)"
                                />
                            </td>
                            <td :data-label="t('queue.waiting')" class="num font-semibold">
                                {{ format.number(queue.waiting) }}
                            </td>
                            <td
                                :data-label="t('queue.oldest')"
                                class="num"
                                :class="isTroubled(queue.status) ? 'font-semibold text-critical' : undefined"
                            >
                                {{
                                    queue.oldestDueSeconds === 0
                                        ? t('common.none')
                                        : format.duration(queue.oldestDueSeconds * 1000)
                                }}
                            </td>
                            <td :data-label="t('queue.reserved')" class="num">{{ format.number(queue.reserved) }}</td>
                            <td :data-label="t('queue.delayed')" class="num">{{ format.number(queue.delayed) }}</td>
                            <td
                                :data-label="t('queue.failures')"
                                class="num"
                                :class="queue.failuresLastHour > 0 ? 'font-semibold text-critical' : undefined"
                            >
                                {{ format.number(queue.failuresLastHour) }}
                            </td>
                            <td :data-label="t('queue.measured')" class="num text-ink-2">
                                <Moment :at="queue.measuredAt" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </QueryState>
</template>

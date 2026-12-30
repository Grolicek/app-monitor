<script setup lang="ts">
import type { ScheduledTask } from '@/api/types';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { usePolling } from '@/composables/usePolling';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, format, counted, known } = useText();
const { slug } = useWorkspace();
const { id } = useEnvironment();
const tasks = usePolling({ key: () => ['tasks', id.value], load: (api, signal) => api.tasks(id.value, signal) });

function resultOf(task: ScheduledTask): string {
    if (task.runningSince !== null) {
        return t('schedule.running', { time: format.value.moment(task.runningSince) });
    }

    if (task.consecutiveFailures > 1) {
        return counted('schedule.failedTimes', task.consecutiveFailures);
    }

    return task.lastStatus === null ? t('schedule.neverRan') : known(`eventStatus.${task.lastStatus}`, task.lastStatus);
}
</script>

<template>
    <QueryState :query="tasks" skeleton="table" :columns="6">
        <template #default="{ data }">
            <EmptyState v-if="data.length === 0" :title="t('schedule.none')" :text="t('schedule.noneText')" />
            <div v-else class="data-table-stack">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('schedule.task') }}</th>
                            <th scope="col">{{ t('schedule.when') }}</th>
                            <th scope="col">{{ t('schedule.result') }}</th>
                            <th scope="col" class="num">{{ t('schedule.lastRun') }}</th>
                            <th scope="col" class="num">{{ t('schedule.duration') }}</th>
                            <th scope="col" class="num">{{ t('schedule.next') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="task in data" :key="task.id">
                            <td class="md:w-2/5 md:max-w-0">
                                <span class="flex min-w-0 items-start gap-2.5">
                                    <StatusMark :status="task.status" hide-label class="mt-1" />
                                    <RouterLink
                                        :to="{
                                            name: 'environment-events',
                                            params: { workspace: slug, environment: id },
                                            query: { type: 'scheduled_task', group: task.groupHash },
                                        }"
                                        class="min-w-0 font-mono text-sm leading-6 break-words no-underline hover:underline"
                                        >{{ task.name }}</RouterLink
                                    >
                                </span>
                            </td>
                            <td :data-label="t('schedule.when')">
                                <span class="font-mono text-sm">{{ task.cron }}</span><span
                                    class="block text-xs text-ink-2"
                                    >{{ task.timezone }}</span
                                >
                            </td>
                            <td
                                :data-label="t('schedule.result')"
                                :class="
                                    task.consecutiveFailures > 0 && task.runningSince === null
                                        ? 'font-semibold text-critical'
                                        : undefined
                                "
                            >
                                {{ resultOf(task) }}
                            </td>
                            <td :data-label="t('schedule.lastRun')" class="num"><Moment :at="task.lastRunAt" /></td>
                            <td :data-label="t('schedule.duration')" class="num">
                                {{
                                    task.lastDurationMs === null
                                        ? t('common.noData')
                                        : format.duration(task.lastDurationMs)
                                }}
                            </td>
                            <td :data-label="t('schedule.next')" class="num">
                                <Moment v-if="task.nextDueAt" :at="task.nextDueAt" /><template v-else>{{
                                    t('common.none')
                                }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </QueryState>
</template>

<script setup lang="ts">
import type { EventSummary } from '@/api/types';
import Moment from '@/components/ui/Moment.vue';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { isFailedEvent } from '@/lib/events';

withDefaults(defineProps<{ events: EventSummary[]; showsType?: boolean }>(), { showsType: false });
const { t, format, known } = useText();
const { slug } = useWorkspace();

function statusOf(event: EventSummary): string {
    if (event.statusCode !== null) {
        return String(event.statusCode);
    }

    return event.status === null ? t('common.noData') : known(`eventStatus.${event.status}`, event.status);
}
</script>

<template>
    <div class="data-table-stack">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col">{{ t('event.name') }}</th>
                    <th v-if="showsType" scope="col">{{ t('event.type') }}</th>
                    <th scope="col">{{ t('event.status') }}</th>
                    <th scope="col">{{ t('event.host') }}</th>
                    <th scope="col" class="num">{{ t('event.duration') }}</th>
                    <th scope="col" class="num">{{ t('event.time') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="event in events" :key="event.id">
                    <td class="md:w-1/2 md:max-w-0">
                        <RouterLink
                            :to="{ name: 'event', params: { workspace: slug, event: event.id } }"
                            class="line-clamp-2 min-w-0 font-medium break-words no-underline hover:underline"
                            >{{ event.name }}</RouterLink
                        >
                    </td>
                    <td v-if="showsType" :data-label="t('event.type')">
                        {{ known(`eventType.${event.type}`, event.type) }}
                    </td>
                    <td
                        :data-label="t('event.status')"
                        :class="isFailedEvent(event) ? 'font-semibold text-critical' : undefined"
                    >
                        {{ statusOf(event) }}
                    </td>
                    <td :data-label="t('event.host')" class="text-ink-2 md:whitespace-nowrap">
                        {{ event.host ?? t('common.noData') }}
                    </td>
                    <td :data-label="t('event.duration')" class="num">
                        {{ event.durationMs === null ? t('common.noData') : format.duration(event.durationMs) }}
                    </td>
                    <td :data-label="t('event.time')" class="num"><Moment :at="event.occurredAt" exact /></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

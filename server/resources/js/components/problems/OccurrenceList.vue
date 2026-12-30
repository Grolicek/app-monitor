<script setup lang="ts">
import { computed } from 'vue';
import type { EventSummary } from '@/api/types';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const props = defineProps<{ events: EventSummary[] }>();
const showsAll = defineModel<boolean>('showsAll', { required: true });
const SHOWN_AT_FIRST = 8;
const { t, format } = useText();
const { slug } = useWorkspace();
const visible = computed(() => (showsAll.value ? props.events : props.events.slice(0, SHOWN_AT_FIRST)));

function detailsOf(event: EventSummary): string {
    const parts = [
        event.host,
        event.release,
        event.durationMs === null ? null : format.value.duration(event.durationMs),
    ];

    return parts.filter((part) => part !== null).join(', ');
}
</script>

<template>
    <ul class="border-t border-line-strong">
        <li
            v-for="event in visible"
            :key="event.id"
            class="flex flex-wrap items-baseline justify-between gap-x-6 border-b border-line py-2.5"
        >
            <RouterLink :to="{ name: 'event', params: { workspace: slug, event: event.id } }" class="link tnum">
                {{ format.day(event.occurredAt) }}, {{ format.clockWithSeconds(event.occurredAt) }}
            </RouterLink>
            <span class="text-ink-2">{{ detailsOf(event) }}</span>
        </li>
    </ul>
    <button v-if="events.length > visible.length" type="button" class="btn mt-4" @click="showsAll = true">
        {{ t('common.more') }}
    </button>
</template>

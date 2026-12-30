<script setup lang="ts">
import { computed } from 'vue';
import type { Status } from '@/api/types';
import { useText } from '@/i18n';

const props = withDefaults(defineProps<{ status: Status; label?: string; hideLabel?: boolean; size?: number }>(), {
    size: 16,
});
const { t } = useText();
const text = computed(() => props.label ?? t(`status.${props.status}`));
</script>

<template>
    <span class="inline-flex items-center gap-2">
        <svg class="flex-none" :width="size" :height="size" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
            <g v-if="status === 'ok'" class="text-ok">
                <circle cx="8" cy="8" r="6.25" fill="none" stroke="currentColor" stroke-width="1.5" />
                <path d="M5.2 8.2l2 2 3.7-4.1" fill="none" stroke="currentColor" stroke-width="1.6" />
            </g>
            <path v-else-if="status === 'warning'" class="fill-warning-mark" d="M8 1.6 15.2 14.4H.8z" />
            <path
                v-else-if="status === 'critical'"
                class="fill-critical"
                fill-rule="evenodd"
                d="M8 .4 15.6 8 8 15.6.4 8zM7.1 4.3h1.8v4.6H7.1zm0 5.7h1.8v1.7H7.1z"
            />
            <g v-else-if="status === 'silent'" class="text-silent">
                <circle cx="8" cy="8" r="6.25" fill="none" stroke="currentColor" stroke-width="1.5" />
                <path d="M3.6 12.4 12.4 3.6" stroke="currentColor" stroke-width="1.5" />
            </g>
            <circle
                v-else
                class="text-ink-3"
                cx="8"
                cy="8"
                r="6.25"
                fill="none"
                stroke="currentColor"
                stroke-width="1.5"
                stroke-dasharray="2.2 2.2"
            />
        </svg>
        <span :class="hideLabel ? 'sr-only' : undefined">{{ text }}</span>
    </span>
</template>

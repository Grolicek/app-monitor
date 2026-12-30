<script setup lang="ts">
import { computed } from 'vue';
import type { Status } from '@/api/types';
import { useText } from '@/i18n';
import StatusGlyph from './StatusGlyph.vue';

const props = withDefaults(defineProps<{ status: Status; label?: string; hideLabel?: boolean; size?: number }>(), {
    size: 18,
});
const { t } = useText();
const text = computed(() => props.label ?? t(`status.${props.status}`));
</script>

<template>
    <span class="inline-flex items-center gap-2 align-middle">
        <StatusGlyph :status="status" :size="size" />
        <span :class="hideLabel ? 'sr-only' : undefined">{{ text }}</span>
    </span>
</template>

<script setup lang="ts">
export interface Segment {
    value: string;
    label: string;
    count?: number;
}

defineProps<{ label: string; segments: Segment[] }>();
const value = defineModel<string>({ required: true });
</script>

<template>
    <div class="segments" role="group" :aria-label="label">
        <button
            v-for="segment in segments"
            :key="segment.value"
            type="button"
            :aria-pressed="segment.value === value"
            @click="value = segment.value"
        >
            {{ segment.label }}
            <span v-if="segment.count !== undefined" class="text-xs font-normal text-ink-2 tnum">{{
                segment.count
            }}</span>
        </button>
    </div>
</template>

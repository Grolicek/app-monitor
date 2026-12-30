<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ name: string }>();
const initials = computed(() => {
    const words = props.name.trim().split(/\s+/);

    return [words[0], words.length > 1 ? words.at(-1) : undefined]
        .map((word) => [...(word ?? '')][0] ?? '')
        .join('')
        .toUpperCase();
});
</script>

<template>
    <span
        class="grid size-9 flex-none place-items-center rounded-full bg-accent-wash text-xs font-semibold text-accent-ink"
        aria-hidden="true"
        >{{ initials }}</span
    >
</template>

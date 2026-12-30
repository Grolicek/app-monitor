<script setup lang="ts">
import { computed } from 'vue';

const SIZES = { small: 'size-7 text-[0.625rem]', normal: 'size-9 text-xs', large: 'size-14 text-xl' };
const props = withDefaults(defineProps<{ name: string; size?: keyof typeof SIZES }>(), { size: 'normal' });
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
        class="grid flex-none place-items-center rounded-full bg-accent-wash font-semibold text-accent-ink"
        :class="SIZES[size]"
        aria-hidden="true"
        >{{ initials }}</span
    >
</template>

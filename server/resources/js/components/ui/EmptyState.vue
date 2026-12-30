<script setup lang="ts">
defineProps<{ title: string; text?: string }>();
</script>

<template>
    <div class="max-w-prose py-8">
        <p class="text-lg font-semibold">{{ title }}</p>
        <p v-if="text" class="mt-1 text-ink-2">{{ text }}</p>
        <div v-if="$slots.default" class="mt-5 flex flex-wrap gap-3"><slot /></div>
    </div>
</template>

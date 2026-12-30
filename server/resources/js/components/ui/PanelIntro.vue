<script setup lang="ts">
defineProps<{ text: string }>();
</script>

<template>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <p class="max-w-prose min-w-0 flex-1 basis-64 text-ink-2">{{ text }}</p>
        <slot />
    </div>
</template>

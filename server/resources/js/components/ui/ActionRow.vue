<script setup lang="ts">
defineProps<{ title: string; text: string }>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-4 first:pt-0 last:pb-0">
        <div class="min-w-0 flex-1 basis-64">
            <p class="font-medium">{{ title }}</p>
            <p class="max-w-prose text-sm text-ink-2">{{ text }}</p>
        </div>
        <div class="flex flex-wrap gap-2"><slot /></div>
    </div>
</template>

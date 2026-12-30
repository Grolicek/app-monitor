<script setup lang="ts">
defineProps<{ size?: number }>();
</script>

<template>
    <svg :width="size ?? 28" :height="size ?? 28" viewBox="0 0 32 32" aria-hidden="true" class="flex-none">
        <rect width="32" height="32" rx="7" class="fill-ink" />
        <path d="M6 18v-5h4V9h4v5h4V7h4v6h4v5z" class="fill-paper" />
        <path d="M18 20.5h4V25h-4z" class="fill-paper" fill-opacity=".6" />
    </svg>
</template>

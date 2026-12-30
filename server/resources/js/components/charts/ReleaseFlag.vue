<script setup lang="ts">
/** A mark that stands on a release line brings only the cloth, the line is its pole. */
defineProps<{ isOnLine?: boolean }>();
</script>

<template>
    <svg class="flex-none text-ink-2" width="8" height="12" viewBox="0 0 8 12" fill="currentColor" aria-hidden="true">
        <path v-if="!isOnLine" d="M0 0h1v12H0z" />
        <path d="M.75 0L8 3.5.75 7z" />
    </svg>
</template>

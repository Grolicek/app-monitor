<script setup lang="ts">
defineProps<{ text: string }>();
</script>

<template>
    <p class="waiting-line" role="status"><span class="waiting-mark" aria-hidden="true" />{{ text }}</p>
</template>

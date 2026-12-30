<script setup lang="ts">
import StatusGlyph from './StatusGlyph.vue';

defineProps<{ id: string; text: string }>();
</script>

<template>
    <p :id="id" class="mt-0.5 flex items-start gap-2 text-sm font-medium text-critical">
        <StatusGlyph status="critical" :size="16" class="mt-0.5" />
        <span>{{ text }}</span>
    </p>
</template>

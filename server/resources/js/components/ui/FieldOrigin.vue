<script setup lang="ts">
import { WandSparkles } from '@lucide/vue';

defineProps<{ id: string; text: string }>();
</script>

<template>
    <p :id="id" class="field-origin"><WandSparkles :size="14" aria-hidden="true" />{{ text }}</p>
</template>

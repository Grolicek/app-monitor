<script setup lang="ts">
import { kindIcon } from '@/lib/moduleStates';

withDefaults(defineProps<{ type?: string; isLarge?: boolean }>(), { type: undefined });
</script>

<template>
    <span class="kind-mark" :class="isLarge ? 'size-14 rounded-lg' : 'size-9 rounded-md'" aria-hidden="true">
        <component :is="kindIcon(type)" v-if="type" :size="isLarge ? 24 : 17" :stroke-width="1.9" />
    </span>
</template>

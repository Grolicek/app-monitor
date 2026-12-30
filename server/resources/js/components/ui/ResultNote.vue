<script setup lang="ts">
import type { Status } from '@/api/types';
import StatusGlyph from './StatusGlyph.vue';

defineProps<{ status: Status; text: string }>();
</script>

<template>
    <div class="flex items-start gap-2.5 rounded-md bg-sunken px-4 py-3">
        <StatusGlyph :status="status" :size="18" class="mt-0.5 flex-none" />
        <div class="min-w-0">
            <p class="font-medium break-words">{{ text }}</p>
            <slot />
        </div>
    </div>
</template>

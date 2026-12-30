<script setup lang="ts" generic="T">
import type { UseQueryReturnType } from '@tanstack/vue-query';
import { computed } from 'vue';
import ErrorState from './ErrorState.vue';
import LoadingState from './LoadingState.vue';

const props = defineProps<{ query: UseQueryReturnType<T, Error>; lines?: number; isPage?: boolean }>();
const data = computed(() => props.query.data.value as T | undefined);
const error = computed(() => props.query.error.value);
const isRefreshing = computed(() => props.query.isPlaceholderData.value);

function retry(): void {
    void props.query.refetch();
}
</script>

<template>
    <div v-if="data !== undefined" class="transition-opacity" :class="isRefreshing ? 'opacity-60' : undefined">
        <slot :data="data as T" />
    </div>
    <div v-else :class="isPage ? 'page py-10' : undefined">
        <ErrorState v-if="error" :error="error" @retry="retry" />
        <LoadingState v-else :lines="lines ?? 5" />
    </div>
</template>

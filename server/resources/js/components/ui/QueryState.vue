<script setup lang="ts" generic="T">
import type { UseQueryReturnType } from '@tanstack/vue-query';
import { computed } from 'vue';
import { useFailure } from '@/composables/useFailure';
import { useMainFailure } from '@/composables/usePageFailure';
import ErrorState from './ErrorState.vue';
import SkeletonBlock, { type SkeletonShape } from './SkeletonBlock.vue';

const props = defineProps<{
    query: UseQueryReturnType<T, Error>;
    skeleton?: SkeletonShape;
    count?: number;
    columns?: number;
    /** One block of several. Its failure stays in its place and does not take the page. */
    isPart?: boolean;
}>();
const data = computed(() => props.query.data.value as T | undefined);
const failure = useFailure(() => props.query);
const isRefreshing = computed(() => props.query.isPlaceholderData.value);

const isShownByPage = useMainFailure(
    () => failure.value,
    () => props.isPart,
);
</script>

<template>
    <div v-if="data !== undefined" class="transition-opacity" :class="isRefreshing ? 'opacity-60' : undefined">
        <slot :data="data as T" />
    </div>
    <template v-else-if="failure"><ErrorState v-if="!isShownByPage" v-bind="failure" /></template>
    <slot v-else name="loading"><SkeletonBlock :shape="skeleton" :count="count" :columns="columns" /></slot>
</template>

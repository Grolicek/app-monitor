<script setup lang="ts" generic="T, M">
import { computed } from 'vue';
import type { usePagedList } from '@/composables/usePagedList';
import { useFailure } from '@/composables/useFailure';
import { useMainFailure } from '@/composables/usePageFailure';
import ErrorState from './ErrorState.vue';
import MoreButton from './MoreButton.vue';
import SkeletonBlock, { type SkeletonShape } from './SkeletonBlock.vue';

const props = defineProps<{
    list: ReturnType<typeof usePagedList<T, M>>;
    skeleton?: SkeletonShape;
    count?: number;
    columns?: number;
    hidesMore?: boolean;
    /** One block of several. Its failure stays in its place and does not take the page. */
    isPart?: boolean;
}>();
const items = computed(() => props.list.items.value);
const failure = useFailure(() => props.list.query);
const isRefreshing = computed(() => props.list.query.isPlaceholderData.value);
const isShownByPage = useMainFailure(
    () => failure.value,
    () => props.isPart,
);
</script>

<template>
    <div v-if="items !== undefined" class="transition-opacity" :class="isRefreshing ? 'opacity-60' : undefined">
        <slot v-if="items.length === 0" name="empty" />
        <template v-else>
            <slot :items="items" />
            <MoreButton
                v-if="!hidesMore"
                :has-more="list.hasMore.value"
                :is-loading="list.isLoadingMore.value"
                @more="list.more"
            />
        </template>
    </div>
    <template v-else-if="failure"><ErrorState v-if="!isShownByPage" v-bind="failure" /></template>
    <slot v-else name="loading"><SkeletonBlock :shape="skeleton" :count="count" :columns="columns" /></slot>
</template>

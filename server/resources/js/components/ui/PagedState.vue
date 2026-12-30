<script setup lang="ts" generic="T, M">
import { computed } from 'vue';
import type { usePagedList } from '@/composables/usePagedList';
import ErrorState from './ErrorState.vue';
import LoadingState from './LoadingState.vue';
import MoreButton from './MoreButton.vue';

const props = defineProps<{ list: ReturnType<typeof usePagedList<T, M>>; lines?: number; hidesMore?: boolean }>();
const items = computed(() => props.list.items.value);
const error = computed(() => props.list.query.error.value);
const isRefreshing = computed(() => props.list.query.isPlaceholderData.value);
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
    <ErrorState v-else-if="error" :error="error" @retry="list.retry" />
    <LoadingState v-else :lines="lines ?? 8" />
</template>

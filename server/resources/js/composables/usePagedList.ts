import { useInfiniteQuery, keepPreviousData } from '@tanstack/vue-query';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import type { WorkspaceApi } from '@/api/endpoints';
import type { Page } from '@/api/types';
import { intervalOf } from './usePolling';
import { useWorkspace } from './useWorkspace';

interface PagedQueryOptions<T, M> {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (cursor: string | null, signal: AbortSignal) => Promise<Page<T, M>>;
    every: number | false;
    enabled?: MaybeRefOrGetter<boolean>;
}

export function usePagedQuery<T, M = object>(options: PagedQueryOptions<T, M>) {
    const query = useInfiniteQuery({
        queryKey: computed(() => [...toValue(options.key)]),
        queryFn: ({ pageParam, signal }) => options.load(pageParam, signal),
        initialPageParam: null as string | null,
        getNextPageParam: (page) => page.meta.nextCursor,
        refetchInterval: intervalOf(options.every),
        placeholderData: keepPreviousData,
        enabled: computed(() => toValue(options.enabled ?? true)),
    });

    return {
        query,
        items: computed<T[] | undefined>(() => query.data.value?.pages.flatMap((page) => page.data) as T[] | undefined),
        meta: computed(() => query.data.value?.pages[0]?.meta as ({ nextCursor: string | null } & M) | undefined),
        hasMore: computed(() => query.hasNextPage.value),
        isLoadingMore: computed(() => query.isFetchingNextPage.value),
        more: () => void query.fetchNextPage(),
    };
}

interface PagedOptions<T, M> {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (api: WorkspaceApi, cursor: string | null, signal: AbortSignal) => Promise<Page<T, M>>;
    every: number | false;
}

export function usePagedList<T, M = object>(options: PagedOptions<T, M>) {
    const { slug, api } = useWorkspace();

    return usePagedQuery<T, M>({
        key: () => [slug.value, ...toValue(options.key)],
        load: (cursor, signal) => options.load(api.value, cursor, signal),
        every: options.every,
        enabled: () => slug.value !== '',
    });
}

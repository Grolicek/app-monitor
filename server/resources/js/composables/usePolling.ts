import { keepPreviousData, useQuery, type UseQueryReturnType } from '@tanstack/vue-query';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import type { WorkspaceApi } from '@/api/endpoints';
import { useWorkspace } from './useWorkspace';

export const POLL = { fast: 15_000, normal: 30_000, slow: 60_000, never: false } as const;

interface PollingOptions<T> {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (api: WorkspaceApi, signal: AbortSignal) => Promise<T>;
    every?: number | false;
    enabled?: MaybeRefOrGetter<boolean>;
    keepPrevious?: boolean;
}

export function usePolling<T>(options: PollingOptions<T>): UseQueryReturnType<T, Error> {
    const { slug, api } = useWorkspace();

    return useQuery<T, Error>({
        queryKey: computed(() => [slug.value, ...toValue(options.key)]),
        queryFn: ({ signal }) => options.load(api.value, signal),
        refetchInterval: options.every ?? POLL.normal,
        refetchIntervalInBackground: false,
        enabled: computed(() => slug.value !== '' && toValue(options.enabled ?? true)),
        placeholderData: options.keepPrevious === true ? (keepPreviousData as never) : undefined,
    }) as UseQueryReturnType<T, Error>;
}

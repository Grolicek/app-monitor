import { keepPreviousData, useQuery, type UseQueryReturnType } from '@tanstack/vue-query';
import { computed, isRef, toValue, type ComputedRef, type MaybeRefOrGetter, type Ref } from 'vue';
import type { WorkspaceApi } from '@/api/endpoints';
import { pollingInterval } from './useLive';
import { useWorkspace } from './useWorkspace';

export const POLL = { fast: 15_000, normal: 30_000, slow: 60_000, never: false } as const;

interface PollingOptions<T> {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (api: WorkspaceApi, signal: AbortSignal) => Promise<T>;
    every?: number | false | Ref<number>;
    enabled?: MaybeRefOrGetter<boolean>;
    keepPrevious?: boolean;
}

export function intervalOf(every: number | false | Ref<number>): number | false | Ref<number> | ComputedRef<number> {
    if (every === false || isRef(every)) {
        return every;
    }

    return pollingInterval(every);
}

export function usePolling<T>(options: PollingOptions<T>): UseQueryReturnType<T, Error> {
    const { slug, api } = useWorkspace();

    return useQuery<T, Error>({
        queryKey: computed(() => [slug.value, ...toValue(options.key)]),
        queryFn: ({ signal }) => options.load(api.value, signal),
        refetchInterval: intervalOf(options.every ?? POLL.normal),
        refetchIntervalInBackground: false,
        enabled: computed(() => slug.value !== '' && toValue(options.enabled ?? true)),
        placeholderData: options.keepPrevious === true ? (keepPreviousData as never) : undefined,
    }) as UseQueryReturnType<T, Error>;
}

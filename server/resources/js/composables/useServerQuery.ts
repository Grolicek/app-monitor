import { useQuery, type UseQueryReturnType } from '@tanstack/vue-query';
import { computed, toValue, type MaybeRefOrGetter, type Ref } from 'vue';
import { intervalOf } from './usePolling';

/** Data of the whole server or of the own account, which belongs to no workspace. */
export function useServerQuery<T>(options: {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (signal: AbortSignal) => Promise<T>;
    every?: number | false | Ref<number>;
    enabled?: MaybeRefOrGetter<boolean>;
    /** How long an answer counts as fresh. */
    freshFor?: number;
}): UseQueryReturnType<T, Error> {
    return useQuery<T, Error>({
        queryKey: computed(() => ['@server', ...toValue(options.key)]),
        queryFn: ({ signal }) => options.load(signal),
        refetchInterval: intervalOf(options.every ?? false),
        enabled: computed(() => toValue(options.enabled ?? true)),
        ...(options.freshFor === undefined ? {} : { staleTime: options.freshFor }),
    }) as UseQueryReturnType<T, Error>;
}

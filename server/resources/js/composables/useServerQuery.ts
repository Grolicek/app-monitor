import { useQuery, type UseQueryReturnType } from '@tanstack/vue-query';
import { computed, toValue, type MaybeRefOrGetter, type Ref } from 'vue';
import { intervalOf } from './usePolling';

/** Data of the whole server or of the own account, which belongs to no workspace. */
export function useServerQuery<T>(options: {
    key: MaybeRefOrGetter<readonly unknown[]>;
    load: (signal: AbortSignal) => Promise<T>;
    every?: number | false | Ref<number>;
}): UseQueryReturnType<T, Error> {
    return useQuery<T, Error>({
        queryKey: computed(() => ['@server', ...toValue(options.key)]),
        queryFn: ({ signal }) => options.load(signal),
        refetchInterval: intervalOf(options.every ?? false),
    }) as UseQueryReturnType<T, Error>;
}

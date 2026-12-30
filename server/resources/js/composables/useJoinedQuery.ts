import type { UseQueryReturnType } from '@tanstack/vue-query';
import { computed } from 'vue';

type Queries<T> = { [K in keyof T]: UseQueryReturnType<T[K], Error> };
type AnyQuery = UseQueryReturnType<unknown, Error>;

/** Several queries as one, so a page that needs all of them loads and fails once. A problem counts as a failure. */
export function useJoinedQuery<T extends object>(
    queries: Queries<T>,
    problem: () => Error | null = () => null,
): UseQueryReturnType<T, Error> {
    const entries = Object.entries(queries) as [string, AnyQuery][];
    const all = entries.map(([, query]) => query);
    const data = computed(() =>
        problem() !== null || all.some((query) => query.data.value === undefined)
            ? undefined
            : (Object.fromEntries(entries.map(([name, query]) => [name, query.data.value])) as T),
    );
    const error = computed(() => problem() ?? firstError());
    const errorUpdateCount = computed(() => all.reduce((sum, query) => sum + query.errorUpdateCount.value, 0));
    const isPlaceholderData = computed(() => all.some((query) => query.isPlaceholderData.value));

    function firstError(): Error | null {
        return all.map((query) => query.error.value).find((found) => found !== null) ?? null;
    }

    async function refetch(): Promise<{ error: Error | null }> {
        await Promise.all(all.map((query) => query.refetch()));

        return { error: error.value };
    }

    const joined = { data, error, errorUpdateCount, isPlaceholderData, refetch };

    return joined as unknown as UseQueryReturnType<T, Error>;
}

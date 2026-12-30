import { computed, shallowRef, watchEffect, type ComputedRef, type Ref } from 'vue';

interface Readable {
    error: Ref<Error | null>;
    data: Ref<unknown>;
    errorUpdateCount: Ref<number>;
    refetch: () => Promise<{ error: Error | null }>;
}

export interface Failure {
    error: Error;
    retry: () => Promise<boolean>;
}

/**
 * The failure of a query that has nothing to show. Every new attempt clears the error of the query, so the last one
 * stays in view until there is an answer. A count above zero means it belongs to the same query.
 */
export function useFailure(read: () => Readable | undefined): ComputedRef<Failure | null> {
    const last = shallowRef<Error | null>(null);

    watchEffect(() => {
        const error = read()?.error.value ?? null;

        if (error !== null) {
            last.value = error;
        }
    });

    async function retry(): Promise<boolean> {
        return (await read()?.refetch())?.error === null;
    }

    return computed(() => {
        const query = read();

        if (query === undefined || query.data.value !== undefined) {
            return null;
        }

        const error = query.error.value ?? (query.errorUpdateCount.value > 0 ? last.value : null);

        return error === null ? null : { error, retry };
    });
}

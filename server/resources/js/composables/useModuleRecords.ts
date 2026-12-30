import type { UseQueryReturnType } from '@tanstack/vue-query';
import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useRoute } from 'vue-router';
import { ApiError } from '@/api/client';
import { usePolling } from './usePolling';

const NEW_RECORD = 'new';

export function useChannels() {
    return usePolling({ key: ['channels'], load: (api, signal) => api.channels(signal) });
}

export function useExports() {
    return usePolling({ key: ['exports'], load: (api, signal) => api.exports(signal) });
}

export function useChecks(environmentId: MaybeRefOrGetter<number>) {
    return usePolling({
        key: () => ['checks', toValue(environmentId)],
        load: (api, signal) => api.checks(toValue(environmentId), signal),
    });
}

export function useModules() {
    return usePolling({ key: ['modules'], load: (api, signal) => api.modules(signal), every: false });
}

/** The record that the address names. The server only lists records, so an unknown id counts as missing here. */
export function useOpenRecord<T extends { id: number }>(parameter: string, list: UseQueryReturnType<T[], Error>) {
    const route = useRoute();
    const isNew = computed(() => route.params[parameter] === NEW_RECORD);
    const record = computed(() => {
        const id = Number(route.params[parameter]);

        return list.data.value?.find((entry) => entry.id === id) ?? null;
    });
    const missing = computed(() => {
        const isUnknown = !isNew.value && list.data.value !== undefined && record.value === null;

        return isUnknown ? new ApiError(404, '') : null;
    });

    return { isNew, record, missing };
}

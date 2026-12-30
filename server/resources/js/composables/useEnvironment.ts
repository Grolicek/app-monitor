import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { MetricRange } from '@/api/types';
import { usePolling } from './usePolling';

export const RANGES: MetricRange[] = ['1h', '24h', '7d', '30d'];
const DEFAULT_RANGE: MetricRange = '24h';

export function useEnvironment() {
    const route = useRoute();
    const id = computed(() => Number(route.params.environment));
    const query = usePolling({
        key: () => ['environment', id.value],
        load: (api, signal) => api.environment(id.value, signal),
        enabled: () => Number.isFinite(id.value),
    });

    return { id, query, environment: computed(() => query.data.value ?? null) };
}

export function useRange() {
    const route = useRoute();
    const router = useRouter();
    const range = computed<MetricRange>(() => RANGES.find((entry) => entry === route.query.range) ?? DEFAULT_RANGE);

    function choose(value: MetricRange): void {
        const query = { ...route.query, range: value === DEFAULT_RANGE ? undefined : value };
        void router.replace({ query });
    }

    return { range, choose };
}

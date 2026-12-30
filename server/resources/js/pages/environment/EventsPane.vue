<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EventTable from '@/components/EventTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterSelect from '@/components/ui/FilterSelect.vue';
import PagedState from '@/components/ui/PagedState.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { usePagedList } from '@/composables/usePagedList';
import { POLL } from '@/composables/usePolling';
import { useText } from '@/i18n';

const TYPES = [
    'request',
    'exception',
    'job_attempt',
    'queued_job',
    'scheduled_task',
    'command',
    'outgoing_request',
    'log',
    'custom',
];
const STATUSES = ['processed', 'failed', 'released', 'skipped'];
const { t } = useText();
const route = useRoute();
const router = useRouter();
const { id } = useEnvironment();
const read = (name: string): string => (typeof route.query[name] === 'string' ? (route.query[name] as string) : '');
const type = computed(() => read('type'));
const group = computed(() => read('group'));
const status = computed(() => read('status'));
const events = usePagedList({
    key: () => ['events', id.value, type.value, group.value, status.value],
    load: (api, cursor, signal) =>
        api.events(id.value, { type: type.value, group: group.value, status: status.value, cursor }, signal),
    every: POLL.normal,
});
const typeOptions = computed(() => [
    { value: '', label: t('filter.any') },
    ...TYPES.map((value) => ({ value, label: t(`eventType.${value}`) })),
]);
const statusOptions = computed(() => [
    { value: '', label: t('filter.any') },
    ...STATUSES.map((value) => ({ value, label: t(`eventStatus.${value}`) })),
]);

function set(name: string, value: string | undefined): void {
    void router.replace({ query: { ...route.query, [name]: value === '' ? undefined : value } });
}
</script>

<template>
    <div>
        <div role="search" class="flex flex-wrap items-end gap-3">
            <FilterSelect
                class="w-full sm:w-56"
                :label="t('event.type')"
                :options="typeOptions"
                :model-value="type"
                @update:model-value="set('type', $event)"
            />
            <FilterSelect
                class="w-full sm:w-56"
                :label="t('event.status')"
                :options="statusOptions"
                :model-value="status"
                @update:model-value="set('status', $event)"
            />
            <button v-if="group" type="button" class="link min-h-10" @click="set('group', undefined)">
                {{ t('event.clearGroup') }}
            </button>
        </div>
        <PagedState :list="events" class="mt-5" skeleton="table" :columns="5">
            <template #default="{ items }"><EventTable :events="items" :shows-type="type === ''" /></template>
            <template #empty><EmptyState :title="t('event.none')" :text="t('event.noneText')" /></template>
        </PagedState>
    </div>
</template>

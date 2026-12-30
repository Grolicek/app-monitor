<script setup lang="ts" generic="T">
import type { UseQueryReturnType } from '@tanstack/vue-query';
import type { Crumb } from '@/components/ui/PageHead.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useText } from '@/i18n';
import type { RecordState } from '@/lib/moduleStates';
import { humanize } from '@/lib/words';
import KindMark from './KindMark.vue';

/** The page of one channel, export or check. A new one has no kind and no state yet. */
defineProps<{
    newTitle: string;
    crumbs: Crumb[];
    isNew: boolean;
    record: { name: string; type: string } | null;
    state: RecordState | null;
    query: UseQueryReturnType<T, Error>;
}>();
const { t, known } = useText();
</script>

<template>
    <PageFrame :query="query" :title="isNew ? newTitle : (record?.name ?? null)" :crumbs="crumbs">
        <template v-if="!isNew" #mark><KindMark :type="record?.type" is-large /></template>
        <template v-if="state" #badges><StatusMark :status="state.status" :label="t(state.label)" /></template>
        <template v-if="!isNew" #below>
            <p class="text-ink-2">
                {{ record ? known(`module.name.${record.type}`, humanize(record.type)) : '\u00a0' }}
            </p>
        </template>
        <QueryState :query="query" skeleton="form">
            <template #default="{ data }">
                <div class="space-y-6"><slot :data="data as T" /></div>
            </template>
        </QueryState>
    </PageFrame>
</template>

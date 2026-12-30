<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Service } from '@/api/types';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PanelIntro from '@/components/ui/PanelIntro.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { humanize } from '@/lib/words';
import ServiceForm from './ServiceForm.vue';

const props = defineProps<{ services: Service[] }>();
const { t, known } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const edited = ref<Service | null>(null);
const isEditing = ref(false);
const isDeleting = ref(false);
const nameOf = computed(() => new Map(props.services.map((service) => [service.id, service.name])));
const columns = computed<Column<Service>[]>(() => [
    { key: 'service', label: t('serviceKind.service'), sortBy: (service) => service.name },
    { key: 'needs', label: t('service.needs') },
    { key: 'seen', label: t('service.heard'), sortBy: (service) => service.lastSeenAt ?? '' },
    { key: 'state', label: t('module.state'), sortBy: (service) => service.status },
]);

function edit(service: Service): void {
    edited.value = service;
    isEditing.value = true;
}

function askToDelete(): void {
    isEditing.value = false;
    isDeleting.value = true;
}

async function remove(): Promise<void> {
    if (edited.value === null) {
        return;
    }

    await api.value.deleteService(edited.value.id);
    await refresh('environment', 'overview');
    succeed(t('service.deleted'));
}

function needsOf(service: Service): string {
    const names = service.dependsOn.map((id) => nameOf.value.get(id) ?? '').filter(Boolean);

    return names.length === 0 ? t('common.none') : names.join(', ');
}
</script>

<template>
    <div>
        <PanelIntro :text="t('service.settingsText')" />
        <EmptyState v-if="services.length === 0" :title="t('service.none')" :text="t('service.noneText')" />
        <DataTable v-else :label="t('environment.pane.services')" :columns="columns" :rows="services" :pick="edit">
            <template #service="{ row }">
                <button type="button" class="text-left font-semibold break-words hover:underline" @click="edit(row)">
                    {{ row.name }}
                </button>
                <p class="text-sm text-ink-2">{{ known(`serviceKind.${row.kind}`, humanize(row.kind)) }}</p>
            </template>
            <template #needs="{ row }">
                <span :class="row.dependsOn.length === 0 ? 'text-ink-2' : undefined">{{ needsOf(row) }}</span>
            </template>
            <template #seen="{ row }"><Moment :at="row.lastSeenAt" class="text-ink-2" /></template>
            <template #state="{ row }"><StatusMark :status="row.status" /></template>
        </DataTable>
        <template v-if="edited">
            <AppDialog v-model:open="isEditing" :title="edited.name"
                ><ServiceForm
                    :key="edited.id"
                    :service="edited"
                    :others="services.filter((entry) => entry.id !== edited?.id)"
                    @saved="isEditing = false"
                    @remove="askToDelete"
            /></AppDialog>
            <ConfirmDialog
                v-model:open="isDeleting"
                :title="t('service.deleteQuestion', { name: edited.name })"
                :text="t('service.deleteText')"
                :action="t('service.delete')"
                :run="remove"
            />
        </template>
    </div>
</template>

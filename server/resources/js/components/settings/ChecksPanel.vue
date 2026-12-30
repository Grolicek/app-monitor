<script setup lang="ts">
import { ref } from 'vue';
import type { Check, Service } from '@/api/types';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import Moment from '@/components/ui/Moment.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useNotice } from '@/composables/useNotice';
import { POLL, usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { humanize } from '@/lib/words';
import ModuleRecordForm, { type ModuleRecord } from './ModuleRecordForm.vue';

const props = defineProps<{ environmentId: number; services: Service[] }>();
const { t, known } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const checks = usePolling({
    key: () => ['checks', props.environmentId],
    load: (client, signal) => client.checks(props.environmentId, signal),
    every: POLL.normal,
});
const modules = usePolling({ key: ['modules'], load: (client, signal) => client.modules(signal), every: false });
const edited = ref<Check | null>(null);
const isEditing = ref(false);
const isDeleting = ref(false);

function open(check: Check | null): void {
    edited.value = check;
    isEditing.value = true;
}

function askToDelete(): void {
    isEditing.value = false;
    isDeleting.value = true;
}

async function save(record: ModuleRecord): Promise<void> {
    const { type, name, config, isEnabled, intervalSeconds, serviceId } = record;
    const body = { type, name, config, isEnabled, intervalSeconds, serviceId };

    if (edited.value === null) {
        await api.value.createCheck(props.environmentId, body);
    } else {
        await api.value.updateCheck(edited.value.id, body);
    }

    await refresh('checks');
    succeed(t(edited.value === null ? 'check.created' : 'check.saved'));
    isEditing.value = false;
}

async function remove(): Promise<void> {
    if (edited.value !== null) {
        await api.value.deleteCheck(edited.value.id);
        await refresh('checks');
        succeed(t('check.deleted'));
    }
}
</script>

<template>
    <div>
        <QueryState :query="checks" :lines="2">
            <template #default="{ data }">
                <ul v-if="data.length > 0" class="mb-5">
                    <li
                        v-for="check in data"
                        :key="check.id"
                        class="flex items-center justify-between gap-6 border-b border-line py-2.5 first:pt-0"
                    >
                        <span class="flex min-w-0 gap-2.5">
                            <StatusMark
                                :status="check.isEnabled ? (check.lastStatus ?? 'unknown') : 'unknown'"
                                hide-label
                                class="mt-1 self-start"
                            />
                            <span class="min-w-0">
                                <strong class="font-semibold">{{ check.name }}</strong>
                                <span class="block text-sm break-words text-ink-2">
                                    {{ known(`module.name.${check.type}`, humanize(check.type))
                                    }}<template v-if="!check.isEnabled">, {{ t('common.off') }}</template
                                    ><template v-else-if="check.lastRunAt">, <Moment :at="check.lastRunAt" /></template
                                    ><template v-if="check.lastSummary">. {{ check.lastSummary }}</template>
                                </span>
                            </span>
                        </span>
                        <button
                            type="button"
                            class="btn"
                            :aria-label="t('common.editThing', { thing: check.name })"
                            @click="open(check)"
                        >
                            {{ t('common.edit') }}
                        </button>
                    </li>
                </ul>
                <p v-else class="mb-4 max-w-prose text-ink-2">{{ t('check.none') }}</p>
            </template>
        </QueryState>
        <button type="button" class="btn" @click="open(null)">{{ t('check.create') }}</button>
        <AppDialog v-model:open="isEditing" :title="edited?.name ?? t('check.create')">
            <ModuleRecordForm
                v-if="modules.data.value"
                :key="edited?.id ?? 'new'"
                :modules="modules.data.value.checks"
                :saved="edited"
                :action="t(edited ? 'common.save' : 'check.create')"
                :type-label="t('check.type')"
                enabled-label="check.enabled"
                :asks="['name', 'timing']"
                :services="services"
                :save="save"
            >
                <template v-if="edited" #secondary
                    ><button type="button" class="btn btn-quiet text-critical" @click="askToDelete">
                        {{ t('check.delete') }}
                    </button></template
                >
            </ModuleRecordForm>
        </AppDialog>
        <ConfirmDialog
            v-if="edited"
            v-model:open="isDeleting"
            :title="t('check.deleteQuestion', { name: edited.name })"
            :text="t('check.deleteText')"
            :action="t('check.delete')"
            :run="remove"
        />
    </div>
</template>

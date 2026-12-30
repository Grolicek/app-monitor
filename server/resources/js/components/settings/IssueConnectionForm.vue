<script setup lang="ts">
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useNotice } from '@/composables/useNotice';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import ModuleRecordForm, { type ModuleRecord } from './ModuleRecordForm.vue';

const props = defineProps<{ project: string }>();
const { t } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const connection = usePolling({
    key: () => ['issue-connection', props.project],
    load: (client, signal) => client.issueConnection(props.project, signal),
    every: false,
});
const modules = usePolling({ key: ['modules'], load: (client, signal) => client.modules(signal), every: false });
const isRemoving = ref(false);
const saved = computed(() => connection.data.value ?? null);

async function save(record: ModuleRecord): Promise<void> {
    await api.value.saveIssueConnection(props.project, {
        type: record.type,
        config: record.config,
        isEnabled: record.isEnabled,
    });
    await refresh('issue-connection');
    succeed(t('issue.saved'));
}

async function remove(): Promise<void> {
    await api.value.deleteIssueConnection(props.project);
    await refresh('issue-connection');
    succeed(t('issue.removed'));
}
</script>

<template>
    <QueryState :query="modules" :lines="2">
        <template #default="{ data }">
            <div v-if="connection.isFetched.value">
                <p v-if="saved?.lastError" class="mb-5 max-w-prose text-critical">
                    {{ t('issue.lastError', { reason: saved.lastError }) }}
                </p>
                <p v-if="saved" class="mb-5 max-w-prose text-ink-2">{{ t('issue.moveText') }}</p>
                <ModuleRecordForm
                    :key="saved?.type ?? 'new'"
                    :modules="data.issueTrackers"
                    :saved="saved"
                    :action="t(saved ? 'common.save' : 'issue.connect')"
                    :type-label="t('issue.type')"
                    enabled-label="issue.enabled"
                    :save="save"
                >
                    <template v-if="saved" #secondary
                        ><button type="button" class="btn btn-quiet text-critical" @click="isRemoving = true">
                            {{ t('issue.remove') }}
                        </button></template
                    >
                </ModuleRecordForm>
                <ConfirmDialog
                    v-model:open="isRemoving"
                    :title="t('issue.removeQuestion')"
                    :text="t('issue.removeText')"
                    :action="t('issue.remove')"
                    :run="remove"
                />
            </div>
        </template>
    </QueryState>
</template>

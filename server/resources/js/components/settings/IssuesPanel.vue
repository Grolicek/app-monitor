<script setup lang="ts">
import { computed } from 'vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import QueryState from '@/components/ui/QueryState.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { useJoinedQuery } from '@/composables/useJoinedQuery';
import { useModules } from '@/composables/useModuleRecords';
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
const query = useJoinedQuery({ connection, modules: useModules() });
const saved = computed(() => connection.data.value ?? null);

async function save({ type, config, isEnabled }: ModuleRecord): Promise<void> {
    await api.value.saveIssueConnection(props.project, { type, config, isEnabled });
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
    <QueryState :query="query" skeleton="form">
        <template #default="{ data }">
            <div class="space-y-6">
                <ResultNote
                    v-if="saved?.lastError"
                    status="critical"
                    :text="t('issue.lastError', { reason: saved.lastError })"
                />
                <ModuleRecordForm
                    :key="saved === null ? 'new' : 'saved'"
                    :modules="data.modules.issueTrackers"
                    :saved="saved"
                    :action="t(saved ? 'common.save' : 'issue.connect')"
                    :type-label="t('issue.type')"
                    enabled-label="issue.enabled"
                    changes-kind
                    :connection-text="saved ? t('issue.moveText') : undefined"
                    :save="save"
                />
                <DeleteSection
                    v-if="saved"
                    :title="t('module.part.removal')"
                    :text="t('issue.removeText')"
                    :action="t('issue.remove')"
                    :question="t('issue.removeQuestion')"
                    :run="remove"
                />
            </div>
        </template>
    </QueryState>
</template>

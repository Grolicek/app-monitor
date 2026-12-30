<script setup lang="ts">
import WorkspaceForm from '@/components/settings/WorkspaceForm.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { usePolling } from '@/composables/usePolling';
import { useText } from '@/i18n';

const { t } = useText();
const settings = usePolling({ key: ['settings'], load: (api, signal) => api.settings(signal), every: false });
</script>

<template>
    <PageFrame :title="t('section.settings-workspace')" :text="t('workspace.text')">
        <QueryState :query="settings" skeleton="form">
            <template #default="{ data }"><WorkspaceForm :settings="data" /></template>
        </QueryState>
    </PageFrame>
</template>

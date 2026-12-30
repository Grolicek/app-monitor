<script setup lang="ts">
import WorkspaceForm from '@/components/settings/WorkspaceForm.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useText } from '@/i18n';

const { t } = useText();
const settings = usePolling({ key: ['settings'], load: (api, signal) => api.settings(signal), every: false });
setPageTitle(() => t('settings.workspace'));
</script>

<template>
    <div>
        <PageHead :title="t('settings.workspace')" />
        <QueryState :query="settings" class="mt-7 border-t border-line-strong pt-7">
            <template #default="{ data }"><WorkspaceForm :settings="data" /></template>
        </QueryState>
    </div>
</template>

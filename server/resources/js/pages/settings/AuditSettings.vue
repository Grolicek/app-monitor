<script setup lang="ts">
import AuditList from '@/components/ui/AuditList.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import { usePagedList } from '@/composables/usePagedList';
import { useText } from '@/i18n';

const { t } = useText();
const audit = usePagedList({
    key: ['audit'],
    load: (api, cursor, signal) => api.audit(null, cursor, signal),
    every: false,
});
</script>

<template>
    <PageFrame :title="t('section.settings-audit')" :text="t('audit.workspaceText')">
        <AuditList :list="audit" />
    </PageFrame>
</template>

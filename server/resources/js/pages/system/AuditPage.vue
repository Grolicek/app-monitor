<script setup lang="ts">
import { systemApi } from '@/api/endpoints';
import type { AuditEntry } from '@/api/types';
import AuditList from '@/components/ui/AuditList.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import { usePagedQuery } from '@/composables/usePagedList';
import { useText } from '@/i18n';

const { t } = useText();
const audit = usePagedQuery<AuditEntry>({
    key: ['@server', 'audit'],
    load: (cursor, signal) => systemApi.audit(cursor, signal),
    every: false,
});
</script>

<template>
    <PageFrame :title="t('section.system-audit')" :text="t('audit.serverText')">
        <AuditList :list="audit" />
    </PageFrame>
</template>

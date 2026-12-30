<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { systemApi } from '@/api/endpoints';
import SystemSectionForm from '@/components/system/SystemSectionForm.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import type { SystemSectionKey } from '@/lib/systemSections';

const { t } = useText();
const route = useRoute();
const section = computed(() => (route.meta.section ?? 'general') as SystemSectionKey);
const saved = useServerQuery({
    key: () => ['settings', section.value],
    load: (signal) => systemApi.section(section.value, signal),
});
</script>

<template>
    <PageFrame :title="t(`section.system-${section}`)" :text="t(`system.text.${section}`)">
        <QueryState :query="saved" skeleton="form">
            <template #default="{ data }">
                <SystemSectionForm v-if="data.section === section" :key="section" :section="section" :saved="data" />
            </template>
        </QueryState>
    </PageFrame>
</template>

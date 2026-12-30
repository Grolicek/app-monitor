<script setup lang="ts">
import { computed } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { SystemSection } from '@/api/types';
import SystemSectionForm from '@/components/system/SystemSectionForm.vue';
import QueryState from '@/components/ui/QueryState.vue';
import WaitingLine from '@/components/ui/WaitingLine.vue';
import { useServerQuery } from '@/composables/useServerQuery';
import { useSetup } from '@/composables/useSetup';
import { useText } from '@/i18n';
import type { SystemDraft, SystemSectionKey } from '@/lib/systemSections';
import StepActions from './StepActions.vue';

/** The form of a section of the system, with the values the server could find. */
const props = defineProps<{
    step: string;
    section: SystemSectionKey;
    preset?: SystemDraft;
    /** Work that belongs to the step and runs after the section is saved. */
    afterSave?: (section: SystemSection) => Promise<void>;
}>();
const FRESH_MS = 5 * 60_000;
const { t } = useText();
const { goOn } = useSetup();
const saved = useServerQuery({
    key: () => ['settings', props.section],
    load: (signal) => systemApi.section(props.section, signal),
});
const canBeFilled = computed(() => saved.data.value?.updatedAt === null);
const suggestions = useServerQuery({
    key: () => ['suggestions', props.step],
    load: (signal) => systemApi.suggestions(props.step, signal),
    enabled: () => canBeFilled.value && props.section !== 'updates',
    freshFor: FRESH_MS,
});

async function proceed(section: SystemSection): Promise<void> {
    await props.afterSave?.(section);
    await goOn(props.step);
}
</script>

<template>
    <QueryState :query="saved" skeleton="form">
        <template #default="{ data }">
            <WaitingLine v-if="canBeFilled && suggestions.isFetching.value" class="mb-4" :text="t('setup.looking')" />
            <SystemSectionForm
                :key="section"
                is-setup
                :section="section"
                :saved="data"
                :suggestions="suggestions.data.value"
                :preset="preset"
                :action="t('setup.save')"
                @saved="proceed"
            >
                <template #secondary><StepActions :step="step" /></template>
            </SystemSectionForm>
        </template>
    </QueryState>
</template>

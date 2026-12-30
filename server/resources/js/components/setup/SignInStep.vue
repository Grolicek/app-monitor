<script setup lang="ts">
import { computed, ref } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { AccountSource, SystemSection } from '@/api/types';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import FormShell from '@/components/ui/FormShell.vue';
import FormSection from '@/components/ui/FormSection.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useForm } from '@/composables/useForm';
import { useServerQuery } from '@/composables/useServerQuery';
import { useSession, loadSession } from '@/composables/useSession';
import { useSetup } from '@/composables/useSetup';
import { useText } from '@/i18n';
import { SOURCE_ICONS, SOURCES } from '@/lib/people';
import { useQueryClient } from '@tanstack/vue-query';
import SectionStep from './SectionStep.vue';
import StepActions from './StepActions.vue';

const { t } = useText();
const { session } = useSession();
const { goOn } = useSetup();
const queryClient = useQueryClient();
const directory = useServerQuery({
    key: ['settings', 'directory'],
    load: (signal) => systemApi.section('directory', signal),
});
const chosen = ref<AccountSource | null>(null);
const way = computed<AccountSource>({
    get: () => chosen.value ?? present(),
    set: (value) => {
        chosen.value = value;
    },
});
const choices = computed(() =>
    SOURCES.map((value) => ({
        value,
        label: t(`source.${value}`),
        hint: t(`source.${value}Hint`),
        icon: SOURCE_ICONS[value],
    })),
);
const localForm = useForm({
    values: {},
    save: async () => {
        await Promise.all((['directory', 'sso'] as const).map(turnOff));
        await loadSession();
        await goOn('sign-in');
    },
});

function present(): AccountSource {
    if (session.value?.signIn.directory.enabled === true) {
        return 'directory';
    }

    return session.value?.oidc.enabled === true ? 'sso' : 'local';
}

/** The values stay for the day somebody wants them again. Only the first one is saved without need, as the answer. */
async function turnOff(section: 'directory' | 'sso'): Promise<void> {
    const saved: SystemSection = await systemApi.section(section);

    if (saved.values.isEnabled === true || section === 'directory') {
        const answer = await systemApi.saveSection(section, { ...saved.values, isEnabled: false });
        queryClient.setQueryData(['@server', 'settings', section], answer);
    }
}
</script>

<template>
    <QueryState :query="directory" skeleton="form">
        <div class="space-y-6">
            <ChoiceCards id="setup-way" v-model="way" :legend="t('setup.wayQuestion')" :choices="choices" />
            <FormShell v-if="way === 'local'" :form="localForm" :action="t('setup.save')" is-page>
                <FormSection :title="t('source.local')">
                    <p class="max-w-prose">{{ t('setup.localText') }}</p>
                </FormSection>
                <template #secondary><StepActions step="sign-in" /></template>
            </FormShell>
            <SectionStep v-else :key="way" step="sign-in" :section="way" :preset="{ isEnabled: true }" />
        </div>
    </QueryState>
</template>

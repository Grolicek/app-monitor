<script setup lang="ts">
import { ref, useId } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { SystemTest, SystemValue } from '@/api/types';
import ActionButton from '@/components/ui/ActionButton.vue';
import FactList from '@/components/ui/FactList.vue';
import FormSection from '@/components/ui/FormSection.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';
import { testInput } from '@/lib/systemSections';

const props = defineProps<{
    section: string;
    input: 'to' | 'username' | null;
    values: () => Record<string, SystemValue>;
}>();
const { t } = useText();
const { user } = useSession();
const id = useId();
const value = ref(props.input === 'to' ? (user.value?.email ?? '') : '');
const isRunning = ref(false);
const result = ref<SystemTest | null>(null);

async function run(): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;
    result.value = null;

    try {
        const entered = props.input === null || value.value.trim() === '' ? {} : { [props.input]: value.value.trim() };
        const input = { ...testInput(props.section), ...entered };
        result.value = await systemApi.testSection(props.section, props.values(), input);
    } catch (error) {
        result.value = { isOk: false, message: failureText(error, t('system.testFailed')), details: [] };
    } finally {
        isRunning.value = false;
    }
}
</script>

<template>
    <FormSection :title="t('system.test')" :text="t(`system.testText.${section}`)">
        <div class="flex flex-wrap items-end gap-3">
            <div v-if="input" class="w-full max-w-xs">
                <label :for="id" class="font-medium">{{ t(`system.testInput.${input}`) }}</label>
                <input
                    :id="id"
                    v-model="value"
                    class="control mt-1.5"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    @keydown.enter.prevent="run"
                />
            </div>
            <ActionButton class="btn" :run="run">
                {{ t(isRunning ? 'system.testing' : `system.testAction.${section}`) }}
            </ActionButton>
        </div>
        <div aria-live="polite">
            <ResultNote
                v-if="result"
                class="max-w-2xl"
                :status="result.isOk ? 'ok' : 'critical'"
                :text="result.message"
            >
                <FactList v-if="result.details.length > 0" class="mt-3" :facts="result.details" is-bare />
            </ResultNote></div
    ></FormSection>
</template>

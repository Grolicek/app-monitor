<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { computed, ref } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { SystemSection } from '@/api/types';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import {
    fieldsOf,
    isShown,
    missingFields,
    SYSTEM_FORMS,
    systemDraftOf,
    systemValuesOf,
    type SystemDraft,
    type SystemSectionKey,
} from '@/lib/systemSections';
import SystemFieldInput from './SystemFieldInput.vue';
import SystemTestPanel from './SystemTestPanel.vue';

const props = defineProps<{ section: SystemSectionKey; saved: SystemSection }>();
const { t, format } = useText();
const { succeed } = useNotice();
const queryClient = useQueryClient();
const isResetting = ref(false);
const secrets = computed(() => props.saved.secrets);
const groups = computed(() =>
    SYSTEM_FORMS[props.section].groups
        .map((group) => ({
            key: group.key,
            fields: group.fields.filter((field) => isShown(props.section, field.name, form.values.draft)),
        }))
        .filter((group) => group.fields.length > 0),
);
const test = computed(() => SYSTEM_FORMS[props.section].test);

function rules(): Rules<{ draft: SystemDraft }> {
    return Object.fromEntries(
        fieldsOf(props.section).map(({ name }) => [
            name,
            ({ draft }) =>
                missingFields(props.section, draft, secrets.value).includes(name)
                    ? t('module.missingField', { name: t(`system.field.${props.section}.${name}`) })
                    : null,
        ]),
    );
}

const form = useForm<{ draft: SystemDraft }>({
    values: { draft: systemDraftOf(props.section, props.saved.values) },
    rules: rules(),
    save: async ({ draft }) => {
        const answer = await systemApi.saveSection(props.section, systemValuesOf(props.section, draft));
        await accept(answer, 'system.saved');
    },
});

async function accept(answer: SystemSection, text: string): Promise<void> {
    queryClient.setQueryData(['@server', 'settings', props.section], answer);
    form.reset({ draft: systemDraftOf(props.section, answer.values) });
    await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['@server', 'audit'] }),
        queryClient.invalidateQueries({ queryKey: ['@server', 'status'] }),
        loadSession(),
    ]);
    succeed(t(text));
}

async function reset(): Promise<void> {
    await accept(await systemApi.resetSection(props.section), 'system.wasReset');
}
</script>

<template>
    <div class="space-y-6">
        <FormShell :form="form" :action="t('common.save')" is-page>
            <FormSection
                v-for="group in groups"
                :key="group.key"
                :title="t(`system.group.${section}.${group.key}`)"
                :text="t(`system.groupText.${section}.${group.key}`)"
            >
                <SystemFieldInput
                    v-for="field in group.fields"
                    :id="fieldId(form.id, field.name)"
                    :key="field.name"
                    v-model="form.values.draft[field.name]!"
                    :section="section"
                    :field="field"
                    :has-secret="secrets[field.name] === true"
                    :error="form.errors[field.name]"
                />
            </FormSection>
            <SystemTestPanel
                v-if="test?.when(form.values.draft)"
                :section="section"
                :input="test.input"
                :values="() => systemValuesOf(section, form.values.draft)"
            />
        </FormShell>
        <p v-if="saved.updatedAt" class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-ink-2">
            <span>{{
                t(saved.updatedBy ? 'system.changedBy' : 'system.changedAt', {
                    name: saved.updatedBy?.name ?? '',
                    time: format.moment(saved.updatedAt),
                })
            }}</span>
            <button type="button" class="link" @click="isResetting = true">{{ t('system.reset') }}</button>
        </p>
        <ConfirmDialog
            v-model:open="isResetting"
            :title="t('system.resetQuestion')"
            :text="t('system.resetText')"
            :action="t('system.reset')"
            :run="reset"
        />
    </div>
</template>

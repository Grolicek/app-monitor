<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { computed, ref, watch } from 'vue';
import { systemApi } from '@/api/endpoints';
import { ApiError } from '@/api/client';
import type { SetupSuggestions, SystemSection } from '@/api/types';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { foundValues, isSame, withFound } from '@/lib/suggestions';
import {
    fieldsOf,
    isShown,
    missingFields,
    SYSTEM_FORMS,
    systemDraftOf,
    systemValuesOf,
    testInput,
    type SystemDraft,
    type SystemSectionKey,
} from '@/lib/systemSections';
import RedirectAddress from './RedirectAddress.vue';
import SystemFieldInput from './SystemFieldInput.vue';
import SystemTestPanel from './SystemTestPanel.vue';

/**
 * The guided setup shows the same form with found values, a preset that needs no field, and its own buttons.
 */
const props = defineProps<{
    section: SystemSectionKey;
    saved: SystemSection;
    isSetup?: boolean;
    suggestions?: SetupSuggestions;
    preset?: SystemDraft;
    action?: string;
}>();
const emit = defineEmits<{ saved: [section: SystemSection] }>();
const { t, format } = useText();
const { succeed } = useNotice();
const queryClient = useQueryClient();
const isResetting = ref(false);
const secrets = computed(() => props.saved.secrets);
const groups = computed(() =>
    SYSTEM_FORMS[props.section].groups
        .map((group) => ({
            key: group.key,
            fields: group.fields.filter(
                (field) =>
                    props.preset?.[field.name] === undefined && isShown(props.section, field.name, form.values.draft),
            ),
        }))
        .filter((group) => group.fields.length > 0),
);
const found = computed(() => (props.isSetup ? foundValues(props.section, props.saved, props.suggestions) : {}));
const start = { ...systemDraftOf(props.section, props.saved.values), ...props.preset };
let acceptedFailure: unknown = null;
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
    values: { draft: withFound(start, start, found.value) },
    rules: rules(),
    save: async ({ draft }) => {
        await tryBeforeSaving(draft);
        const answer = await systemApi.saveSection(props.section, systemValuesOf(props.section, draft));
        await accept(answer, 'system.saved');
        emit('saved', answer);
    },
});

function originOf(name: string): string | undefined {
    const value = found.value[name];

    return value !== undefined && isSame(value.draft, form.values.draft[name])
        ? t(`setup.from.${value.place}`)
        : undefined;
}

/** A failed try is shown once. The person may know better than the server, so the second press saves. */
async function tryBeforeSaving(draft: SystemDraft): Promise<void> {
    const name = test.value?.triesBeforeSaving;
    const value = name === undefined ? undefined : draft[name];

    if (
        name === undefined ||
        value === acceptedFailure ||
        (!props.isSetup && isSame(value, systemDraftOf(props.section, props.saved.values)[name]))
    ) {
        return;
    }

    const outcome = await systemApi.testSection(
        props.section,
        systemValuesOf(props.section, draft),
        testInput(props.section),
    );
    const isFormWrong = outcome.details.length > 0;

    if (!outcome.isOk && !isFormWrong) {
        acceptedFailure = value;
        throw new ApiError(422, '', { [name]: [t('system.saveAnyway', { reason: outcome.message })] });
    }
}

watch(found, (values) => {
    const filled = { draft: withFound(form.values.draft, start, values) };

    if (form.isDirty) {
        form.values.draft = filled.draft;
    } else {
        form.reset(filled);
    }
});

async function accept(answer: SystemSection, text: string): Promise<void> {
    queryClient.setQueryData(['@server', 'settings', props.section], answer);
    form.reset({ draft: systemDraftOf(props.section, answer.values) });
    await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['@server', 'audit'] }),
        queryClient.invalidateQueries({ queryKey: ['@server', 'status'] }),
        loadSession(),
    ]);

    if (!props.isSetup) {
        succeed(t(text));
    }
}

async function reset(): Promise<void> {
    await accept(await systemApi.resetSection(props.section), 'system.wasReset');
}
</script>

<template>
    <div class="space-y-6">
        <FormShell :form="form" :action="action ?? t('common.save')" is-page>
            <template v-if="$slots.secondary" #secondary><slot name="secondary" /></template>
            <FormSection
                v-for="group in groups"
                :key="group.key"
                :title="t(`system.group.${section}.${group.key}`)"
                :text="t(`system.groupText.${section}.${group.key}`)"
            >
                <RedirectAddress v-if="section === 'sso' && group.key === 'provider'" />
                <SystemFieldInput
                    v-for="field in group.fields"
                    :id="fieldId(form.id, field.name)"
                    :key="field.name"
                    v-model="form.values.draft[field.name]!"
                    :section="section"
                    :field="field"
                    :has-secret="secrets[field.name] === true"
                    :origin="originOf(field.name)"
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
        <p v-if="saved.updatedAt && !isSetup" class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-ink-2">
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

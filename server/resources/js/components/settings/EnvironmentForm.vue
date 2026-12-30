<script setup lang="ts">
import type { WithToken } from '@/api/endpoints';
import type { EnvironmentDetail } from '@/api/types';
import CheckField from '@/components/ui/CheckField.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';

const props = defineProps<{ project: string; environment?: EnvironmentDetail; suggestedName?: string }>();
const emit = defineEmits<{ created: [environment: WithToken<EnvironmentDetail>] }>();
const { t } = useText();
const { api } = useWorkspace();
const { succeed } = useNotice();
const { refresh } = useRefresh();
const form = useForm({
    values: {
        name: props.environment?.environmentName ?? props.suggestedName ?? '',
        isProduction: props.environment?.isProduction ?? true,
    },
    rules: { name: (values) => missing(values.name, t('environment.missingName')) },
    save: async (values) => {
        const body = { ...values, name: values.name.trim() };

        if (props.environment === undefined) {
            const created = await api.value.createEnvironment(props.project, body);
            emit('created', created);
            await refresh('projects', 'project');
        } else {
            await api.value.updateEnvironment(props.environment.environmentId, body);
            await refresh('projects', 'project', 'environment');
            succeed(t('environment.saved'));
        }
    },
});
</script>

<template>
    <FormShell
        :form="form"
        :action="t(environment ? 'common.save' : 'environment.create')"
        :is-page="environment !== undefined"
    >
        <FormSection :title="t('project.general')" :is-bare="environment === undefined">
            <TextField
                :id="fieldId(form.id, 'name')"
                v-model="form.values.name"
                :label="t('environment.name')"
                :hint="environment ? undefined : t('environment.nameHint')"
                autocomplete="off"
                :error="form.errors.name"
            />
            <CheckField
                :id="fieldId(form.id, 'isProduction')"
                v-model="form.values.isProduction"
                :label="t('environment.production')"
                :hint="t('environment.productionHint')"
            />
        </FormSection>
    </FormShell>
</template>

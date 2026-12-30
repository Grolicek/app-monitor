<script setup lang="ts">
import type { Project } from '@/api/types';
import CheckField from '@/components/ui/CheckField.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';

const props = defineProps<{ project?: Project }>();
const emit = defineEmits<{ saved: [project: Project] }>();
const PLATFORMS = ['laravel', 'node', 'rust', 'other'];
const { t } = useText();
const { api } = useWorkspace();
const { succeed } = useNotice();
const { refresh } = useRefresh();
const form = useForm({
    values: {
        name: props.project?.name ?? '',
        platform: props.project?.platform ?? 'laravel',
        observeOnly: props.project?.observeOnly ?? true,
    },
    rules: { name: (values) => missing(values.name, t('project.missingName')) },
    save: async (values) => {
        const body = { ...values, name: values.name.trim() };
        const saved =
            props.project === undefined
                ? await api.value.createProject(body)
                : await api.value.updateProject(props.project.slug, body);
        await refresh('projects', 'project');
        succeed(t(props.project === undefined ? 'project.created' : 'project.saved'));
        emit('saved', saved);
    },
});
</script>

<template>
    <FormShell :form="form" :action="t(project ? 'common.save' : 'project.create')" :is-page="project !== undefined">
        <FormSection :title="t('project.general')" :is-bare="project === undefined">
            <TextField
                :id="fieldId(form.id, 'name')"
                v-model="form.values.name"
                :label="t('project.name')"
                autocomplete="off"
                :error="form.errors.name"
            />
            <SelectField
                :id="fieldId(form.id, 'platform')"
                v-model="form.values.platform"
                :label="t('project.platform')"
                width="short"
                :options="PLATFORMS.map((value) => ({ value, label: t(`platform.${value}`) }))"
                :error="form.errors.platform"
            />
            <CheckField
                :id="fieldId(form.id, 'observeOnly')"
                v-model="form.values.observeOnly"
                :label="t('project.observe')"
                :hint="t('project.observeHint')"
            />
        </FormSection>
    </FormShell>
</template>

<script setup lang="ts">
import FormShell from '@/components/ui/FormShell.vue';
import TextareaField from '@/components/ui/TextareaField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useProblemActions } from '@/composables/useProblemActions';
import { useText } from '@/i18n';

const props = defineProps<{ problemId: number }>();
const { t } = useText();
const { comment } = useProblemActions();
const form = useForm({
    values: { text: '' },
    rules: { text: (values) => (values.text.trim() === '' ? t('comment.missing') : null) },
    save: async (values) => {
        if (await comment(props.problemId, values.text.trim())) {
            form.reset({ text: '' });
        }
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('comment.action')">
        <TextareaField
            :id="fieldId(form.id, 'text')"
            v-model="form.values.text"
            :label="t('comment.label')"
            :error="form.errors.text"
            :rows="3"
        />
    </FormShell>
</template>

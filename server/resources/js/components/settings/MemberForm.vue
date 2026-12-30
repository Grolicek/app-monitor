<script setup lang="ts">
import type { Role } from '@/api/types';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { emailProblem, missing } from '@/lib/rules';

const emit = defineEmits<{ invited: [name: string, url: string | null] }>();
const { t } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const form = useForm({
    values: { name: '', email: '', role: 'member' },
    rules: {
        name: (values) => missing(values.name, t('field.missingName')),
        email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
    },
    save: async (values) => {
        const answer = await api.value.createMember({
            name: values.name.trim(),
            email: values.email.trim(),
            role: values.role as Role,
        });
        await refresh('members');
        emit('invited', values.name.trim(), answer.inviteUrl);
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('member.create')">
        <TextField
            :id="fieldId(form.id, 'name')"
            v-model="form.values.name"
            :label="t('field.name')"
            autocomplete="off"
            :error="form.errors.name"
        />
        <TextField
            :id="fieldId(form.id, 'email')"
            v-model="form.values.email"
            :label="t('field.email')"
            type="email"
            autocomplete="off"
            autocapitalize="none"
            spellcheck="false"
            :error="form.errors.email"
        />
        <ChoiceField
            :id="fieldId(form.id, 'role')"
            v-model="form.values.role"
            :legend="t('member.role')"
            :choices="
                ['member', 'viewer', 'owner'].map((role) => ({
                    value: role,
                    label: t(`role.${role}`),
                    hint: t(`role.${role}Hint`),
                }))
            "
            :error="form.errors.role"
        />
    </FormShell>
</template>

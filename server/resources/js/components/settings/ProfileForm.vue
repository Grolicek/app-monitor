<script setup lang="ts">
import { computed } from 'vue';
import { account } from '@/api/endpoints';
import type { Locale } from '@/api/types';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { emailProblem, missing } from '@/lib/rules';

const { t } = useText();
const { user, mailEnabled } = useSession();
const { succeed } = useNotice();
const form = useForm({
    values: {
        name: user.value?.name ?? '',
        email: user.value?.email ?? '',
        locale: (user.value?.locale ?? 'en') as string,
        current_password: '',
    },
    rules: {
        name: (values) => missing(values.name, t('field.missingName')),
        email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
        current_password: (values) =>
            changesEmail(values.email) ? missing(values.current_password, t('field.missingCurrentPassword')) : null,
    },
    save: async (values) => {
        const newEmail = changesEmail(values.email) ? values.email.trim() : null;
        await account.updateProfile({
            name: values.name.trim(),
            email: values.email.trim(),
            locale: values.locale as Locale,
            ...(newEmail === null ? {} : { current_password: values.current_password }),
        });
        await loadSession();
        form.values.current_password = '';
        form.values.email = user.value?.email ?? '';
        succeed(newEmail === null ? t('account.profileSaved') : t('account.linkSent', { email: newEmail }));
    },
});
const isManaged = computed(() => user.value?.source !== 'local');
const asksForPassword = computed(() => changesEmail(form.values.email));

function changesEmail(value: string): boolean {
    return value.trim().toLowerCase() !== user.value?.email.toLowerCase();
}
</script>

<template>
    <FormShell :form="form" :action="t('account.saveProfile')" is-page>
        <FormSection :title="t('member.person')" :text="isManaged ? t('account.managedText') : t('account.personText')">
            <TextField
                :id="fieldId(form.id, 'name')"
                v-model="form.values.name"
                :label="t('field.yourName')"
                autocomplete="name"
                :readonly="isManaged"
                :error="form.errors.name"
            />
            <TextField
                :id="fieldId(form.id, 'email')"
                v-model="form.values.email"
                :label="t('field.email')"
                type="email"
                autocomplete="email"
                autocapitalize="none"
                spellcheck="false"
                :readonly="isManaged || !mailEnabled"
                :hint="mailEnabled || isManaged ? undefined : t('account.emailNeedsMail')"
                :error="form.errors.email"
            />
            <PasswordField
                v-if="asksForPassword"
                :id="fieldId(form.id, 'current_password')"
                v-model="form.values.current_password"
                :label="t('field.currentPassword')"
                :hint="t('account.emailNeedsPassword')"
                autocomplete="current-password"
                :error="form.errors.current_password"
            />
        </FormSection>
        <FormSection :title="t('account.language')" :text="t('account.languageText')">
            <SelectField
                :id="fieldId(form.id, 'locale')"
                v-model="form.values.locale"
                :label="t('account.language')"
                width="short"
                :options="[
                    { value: 'en', label: 'English' },
                    { value: 'sk', label: 'Slovenčina' },
                ]"
                :error="form.errors.locale"
            />
        </FormSection>
    </FormShell>
</template>

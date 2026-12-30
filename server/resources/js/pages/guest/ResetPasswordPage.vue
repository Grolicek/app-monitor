<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { account } from '@/api/endpoints';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';
import { PASSWORD_MINIMUM, passwordProblem } from '@/lib/rules';

const { t } = useText();
const route = useRoute();
const router = useRouter();
const { succeed } = useNotice();
const email = computed(() => String(route.query.email ?? ''));
const form = useForm({
    values: { password: '' },
    rules: {
        password: (values) =>
            passwordProblem(
                values.password,
                t('field.missingPassword'),
                t('field.shortPassword', { n: PASSWORD_MINIMUM }),
            ),
    },
    showsInTitle: true,
    save: async (values) => {
        await account.resetPassword({
            token: route.params.token,
            email: email.value,
            password: values.password,
            password_confirmation: values.password,
        });
        succeed(t('reset.done'));
        await router.push({ name: 'login' });
    },
});

setPageTitle(() => t('reset.title'));
</script>

<template>
    <div>
        <h1 class="text-3xl font-semibold">{{ t('reset.title') }}</h1>
        <p class="mt-2 mb-6 text-ink-2">{{ t('reset.text', { email }) }}</p>
        <FormShell :form="form" :action="t('reset.action')">
            <PasswordField
                :id="fieldId(form.id, 'password')"
                v-model="form.values.password"
                :label="t('field.choosePassword')"
                :hint="t('field.passwordHint', { n: PASSWORD_MINIMUM })"
                autocomplete="new-password"
                :error="form.errors.password ?? form.errors.email"
            />
        </FormShell>
    </div>
</template>

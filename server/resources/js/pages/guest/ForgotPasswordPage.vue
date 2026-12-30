<script setup lang="ts">
import { ref } from 'vue';
import { account } from '@/api/endpoints';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';
import { emailProblem } from '@/lib/rules';

const { t } = useText();
const sentTo = ref<string | null>(null);
const form = useForm({
    values: { email: '' },
    rules: { email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')) },
    showsInTitle: true,
    save: async (values) => {
        await account.forgotPassword(values.email.trim());
        sentTo.value = values.email.trim();
    },
});

setPageTitle(() => t('forgot.title'));
</script>

<template>
    <div>
        <p class="mb-4">
            <RouterLink :to="{ name: 'login' }" class="link">{{ t('forgot.back') }}</RouterLink>
        </p>
        <h1 class="text-3xl font-semibold">{{ t('forgot.title') }}</h1>
        <div role="status">
            <p v-if="sentTo" class="mt-4">{{ t('forgot.sent', { email: sentTo }) }}</p>
        </div>
        <template v-if="!sentTo">
            <p class="mt-2 mb-6 text-ink-2">{{ t('forgot.text') }}</p>
            <FormShell :form="form" :action="t('forgot.action')">
                <TextField
                    :id="fieldId(form.id, 'email')"
                    v-model="form.values.email"
                    :label="t('field.email')"
                    type="email"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    :error="form.errors.email"
                />
            </FormShell>
        </template>
    </div>
</template>

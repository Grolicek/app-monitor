<script setup lang="ts">
import { computed, ref } from 'vue';
import { account } from '@/api/endpoints';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { setPageTitle } from '@/composables/usePageTitle';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { emailProblem } from '@/lib/rules';

const { t } = useText();
const { session, mailEnabled } = useSession();
const elsewhere = computed(() =>
    [session.value?.signIn.directory, session.value?.oidc].filter((place) => place?.enabled === true),
);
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
            <template v-if="sentTo">
                <p class="mt-4">{{ t('forgot.sent', { email: sentTo }) }}</p>
                <p class="mt-3 text-sm text-ink-2">{{ t('forgot.late') }}</p>
            </template>
        </div>
        <p v-if="!mailEnabled" class="mt-4 text-ink-2">{{ t('forgot.noMail') }}</p>
        <template v-else-if="!sentTo">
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
        <ul v-if="elsewhere.length > 0" class="mt-8 space-y-4 border-t border-line pt-6 text-sm">
            <li v-for="place in elsewhere" :key="place?.label ?? ''">
                <p class="font-semibold">
                    {{ t('forgot.elsewhere', { name: place?.label ?? t('login.oidcDefault') }) }}
                </p>
                <p class="mt-0.5 text-ink-2">
                    {{ t('forgot.elsewhereText') }}
                    <a v-if="place?.passwordUrl" :href="place.passwordUrl" class="link" rel="noreferrer">{{
                        t('forgot.elsewhereLink')
                    }}</a>
                    <template v-else>{{ t('forgot.elsewhereAsk') }}</template>
                </p>
            </li>
        </ul>
    </div>
</template>

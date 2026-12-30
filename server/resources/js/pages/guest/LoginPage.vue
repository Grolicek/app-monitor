<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { withQuery } from '@/api/client';
import { account } from '@/api/endpoints';
import CheckField from '@/components/ui/CheckField.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { setPageTitle } from '@/composables/usePageTitle';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { localPath } from '@/lib/navigation';
import { missing } from '@/lib/rules';

const { t, known } = useText();
const route = useRoute();
const router = useRouter();
const { session, productName } = useSession();
const usesUsername = computed(() => session.value?.signIn.usesUsername === true);
const step = ref<'password' | 'code' | 'recovery'>('password');
const oidcError = computed(() =>
    typeof route.query.error === 'string'
        ? known(`login.error.${route.query.error}`, t('login.error.oidc_failed'))
        : null,
);
const oidcAddress = computed(() =>
    withQuery('/auth/oidc/redirect', { next: route.query.next === undefined ? null : localPath(route.query.next) }),
);
const title = computed(() =>
    step.value === 'password' ? t('login.title', { name: productName.value }) : t('login.codeTitle'),
);

async function enter(): Promise<void> {
    await loadSession();
    await router.push(localPath(route.query.next));
}

const passwordForm = useForm({
    values: { email: '', password: '', remember: false },
    rules: {
        email: (values) =>
            missing(values.email, t(usesUsername.value ? 'login.missingEmailOrUsername' : 'login.missingEmail')),
        password: (values) => missing(values.password, t('login.missingPassword')),
    },
    showsInTitle: true,
    save: async (values) => {
        const answer = await account.login({ ...values, email: values.email.trim() });

        if (answer?.two_factor === true) {
            step.value = 'code';
        } else {
            await enter();
        }
    },
});
const codeForm = useForm({
    values: { code: '' },
    rules: { code: (values) => missing(values.code, t('login.missingCode')) },
    showsInTitle: true,
    save: async (values) => {
        await account.challenge({ code: values.code.replace(/\s/g, '') });
        await enter();
    },
});
const recoveryForm = useForm({
    values: { recovery_code: '' },
    rules: { recovery_code: (values) => missing(values.recovery_code, t('login.missingRecovery')) },
    showsInTitle: true,
    save: async (values) => {
        await account.challenge({ recovery_code: values.recovery_code.trim() });
        await enter();
    },
});

setPageTitle(() => title.value);
</script>

<template>
    <div>
        <h1 class="text-3xl font-semibold">{{ title }}</h1>
        <template v-if="step === 'password'">
            <p
                v-if="oidcError"
                class="mt-5 rounded-md border-2 border-critical bg-critical-wash px-4 py-3"
                role="alert"
            >
                {{ oidcError }}
            </p>
            <div v-if="session?.oidc.enabled" class="mt-7">
                <a :href="oidcAddress" class="btn w-full">{{
                    t('login.oidc', { name: session.oidc.label ?? t('login.oidcDefault') })
                }}</a>
                <p class="mt-7 border-t border-line pt-6 text-ink-2">{{ t('login.or') }}</p>
            </div>
            <p class="mb-4" :class="session?.oidc.enabled ? 'mt-1' : 'mt-3'">
                <RouterLink :to="{ name: 'forgot-password' }" class="link">{{ t('login.forgot') }}</RouterLink>
            </p>
            <FormShell :form="passwordForm" :action="t('login.action')">
                <TextField
                    :id="fieldId(passwordForm.id, 'email')"
                    v-model="passwordForm.values.email"
                    :label="t(usesUsername ? 'login.emailOrUsername' : 'field.email')"
                    :hint="
                        session?.signIn.directory.enabled && session.signIn.directory.label
                            ? t('login.directory', { name: session.signIn.directory.label })
                            : undefined
                    "
                    :type="usesUsername ? 'text' : 'email'"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    :error="passwordForm.errors.email"
                />
                <PasswordField
                    :id="fieldId(passwordForm.id, 'password')"
                    v-model="passwordForm.values.password"
                    :label="t('field.password')"
                    autocomplete="current-password"
                    :error="passwordForm.errors.password"
                />
                <CheckField
                    :id="fieldId(passwordForm.id, 'remember')"
                    v-model="passwordForm.values.remember"
                    :label="t('login.remember')"
                />
            </FormShell>
        </template>
        <template v-else-if="step === 'code'">
            <p class="mt-2 mb-4 text-ink-2">{{ t('login.codeText') }}</p>
            <p class="mb-6">
                <button type="button" class="link" @click="step = 'recovery'">{{ t('login.useRecovery') }}</button>
            </p>
            <FormShell key="code" :form="codeForm" :action="t('login.confirm')">
                <TextField
                    :id="fieldId(codeForm.id, 'code')"
                    v-model="codeForm.values.code"
                    :label="t('field.code')"
                    width="short"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    :error="codeForm.errors.code"
                />
            </FormShell>
        </template>
        <template v-else>
            <p class="mt-2 mb-4 text-ink-2">{{ t('login.recoveryText') }}</p>
            <p class="mb-6">
                <button type="button" class="link" @click="step = 'code'">{{ t('login.useCode') }}</button>
            </p>
            <FormShell key="recovery" :form="recoveryForm" :action="t('login.confirm')">
                <TextField
                    :id="fieldId(recoveryForm.id, 'recovery_code')"
                    v-model="recoveryForm.values.recovery_code"
                    :label="t('field.recoveryCode')"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    :error="recoveryForm.errors.recovery_code"
                />
            </FormShell>
        </template>
    </div>
</template>

<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query';
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import { account } from '@/api/endpoints';
import SignedInInvitation from '@/components/account/SignedInInvitation.vue';
import FormShell from '@/components/ui/FormShell.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { setPageTitle } from '@/composables/usePageTitle';
import { currentSession, loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { proofOf } from '@/lib/links';
import { missing, PASSWORD_MINIMUM, passwordProblem } from '@/lib/rules';

const { t, format } = useText();
const route = useRoute();
const router = useRouter();
const id = computed(() => String(route.params.invitation));
const proof = computed(() => proofOf(route.query));
const invitation = useQuery({
    queryKey: ['invitation', id, proof],
    queryFn: () => account.invitation(id.value, proof.value),
    refetchOnWindowFocus: false,
});
const isUsed = computed(() => invitation.error.value instanceof ApiError && invitation.error.value.status === 410);
const form = useForm({
    values: { name: '', password: '' },
    rules: {
        name: (values) => missing(values.name, t('field.missingName')),
        password: (values) =>
            passwordProblem(
                values.password,
                t('field.missingPassword'),
                t('field.shortPassword', { n: PASSWORD_MINIMUM }),
            ),
    },
    showsInTitle: true,
    save: async (values) => {
        await accept({ ...values, password_confirmation: values.password });
    },
});

async function accept(body: object): Promise<void> {
    const before = currentSession()?.workspaces.map((workspace) => workspace.id) ?? [];
    await account.acceptInvitation(id.value, proof.value, body);
    const { workspaces } = await loadSession();
    const joined = workspaces.find((workspace) => !before.includes(workspace.id));
    await router.push(
        joined === undefined ? { name: 'home' } : { name: 'overview', params: { workspace: joined.slug } },
    );
}

watch(
    () => invitation.data.value,
    (data) => {
        if (data !== undefined && form.values.name === '') {
            form.values.name = data.name;
        }
    },
    { immediate: true },
);
setPageTitle(() => t('invitation.page'));
</script>

<template>
    <div>
        <template v-if="invitation.data.value">
            <h1 class="text-3xl font-semibold">
                {{ t('invitation.title', { name: invitation.data.value.workspaceName }) }}
            </h1>
            <SignedInInvitation
                v-if="invitation.data.value.hasAccount"
                :invitation="invitation.data.value"
                :accept="accept"
            />
            <template v-else>
                <p class="mt-3 mb-7 text-ink-2">
                    {{
                        t('invitation.text', {
                            email: invitation.data.value.email,
                            time: format.moment(invitation.data.value.expiresAt),
                        })
                    }}
                </p>
                <FormShell :form="form" :action="t('invitation.action')">
                    <TextField
                        :id="fieldId(form.id, 'name')"
                        v-model="form.values.name"
                        :label="t('field.yourName')"
                        autocomplete="name"
                        :error="form.errors.name"
                    />
                    <PasswordField
                        :id="fieldId(form.id, 'password')"
                        v-model="form.values.password"
                        :label="t('field.choosePassword')"
                        :hint="t('field.passwordHint', { n: PASSWORD_MINIMUM })"
                        autocomplete="new-password"
                        :error="form.errors.password"
                    />
                </FormShell>
            </template>
        </template>
        <div v-else-if="invitation.error.value" role="alert">
            <h1 class="text-3xl font-semibold">{{ t(isUsed ? 'invitation.usedTitle' : 'invitation.brokenTitle') }}</h1>
            <p class="mt-3 text-ink-2">{{ t(isUsed ? 'invitation.usedText' : 'invitation.brokenText') }}</p>
            <RouterLink :to="{ name: 'login' }" class="btn mt-6">{{ t('login.action') }}</RouterLink>
        </div>
        <SkeletonBlock v-else shape="text" />
    </div>
</template>

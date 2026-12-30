<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { computed } from 'vue';
import { account } from '@/api/endpoints';
import PasswordForm from '@/components/settings/PasswordForm.vue';
import TwoFactorPanel from '@/components/settings/TwoFactorPanel.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import FormSection from '@/components/ui/FormSection.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SessionList from '@/components/users/SessionList.vue';
import { useNotice } from '@/composables/useNotice';
import { useServerQuery } from '@/composables/useServerQuery';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';

const { t } = useText();
const { session, user } = useSession();
const passwordUrl = computed(() =>
    user.value?.source === 'directory' ? session.value?.signIn.directory.passwordUrl : session.value?.oidc.passwordUrl,
);
const { succeed } = useNotice();
const queryClient = useQueryClient();
const sessions = useServerQuery({ key: ['sessions'], load: (signal) => account.sessions(signal) });

async function end(action: () => Promise<unknown>): Promise<void> {
    await action();
    await queryClient.invalidateQueries({ queryKey: ['@server', 'sessions'] });
    succeed(t('session.ended'));
}
</script>

<template>
    <PageFrame :title="t('section.account-security')" :text="t('account.securityText')">
        <p v-if="user?.mustEnableTwoFactor" class="mb-6 rounded-md bg-accent-wash px-4 py-3" role="status">
            <strong class="font-semibold">{{ t('twoFactor.needed') }}</strong> {{ t('twoFactor.neededText') }}
        </p>
        <div class="card">
            <FormSection :title="t('account.twoFactor')" :text="t('twoFactor.text')"><TwoFactorPanel /></FormSection>
            <FormSection :title="t('account.password')" :text="t('account.passwordText')">
                <PasswordForm v-if="user?.source === 'local'" />
                <p v-else class="max-w-prose text-ink-2">
                    {{ t(`source.${user?.source ?? 'sso'}Password`) }}
                    <a v-if="passwordUrl" :href="passwordUrl" class="link" target="_blank" rel="noreferrer">{{
                        t('forgot.elsewhereLink')
                    }}</a>
                </p>
            </FormSection>
            <FormSection :title="t('session.title')" :text="t('session.ownText')">
                <QueryState is-part :query="sessions" skeleton="text">
                    <template #default="{ data }">
                        <SessionList :sessions="data" :end="(id) => end(() => account.endSession(id))" />
                        <ActionButton
                            v-if="data.length > 1"
                            class="btn mt-5"
                            :run="() => end(account.endOtherSessions)"
                        >
                            {{ t('session.endOthers') }}
                        </ActionButton>
                    </template>
                </QueryState>
            </FormSection>
        </div>
    </PageFrame>
</template>

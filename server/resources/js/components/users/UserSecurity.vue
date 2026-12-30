<script setup lang="ts">
import { ref } from 'vue';
import type { AccountSource, MemberDetail } from '@/api/types';
import ActionButton from '@/components/ui/ActionButton.vue';
import ActionRow from '@/components/ui/ActionRow.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import CheckField from '@/components/ui/CheckField.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useMemberActions } from '@/composables/useMemberActions';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';
import SessionList from './SessionList.vue';
import SourceChoice from './SourceChoice.vue';

const props = defineProps<{ member: MemberDetail }>();
const { t } = useText();
const { succeed } = useNotice();
const { api, changed } = useMemberActions();
const passwordLink = ref('');
const isLinkOpen = ref(false);
const isResetting = ref(false);
const form = useForm({
    values: {
        source: props.member.source as AccountSource,
        username: props.member.account.username ?? '',
        isAdministrator: props.member.isAdministrator,
    },
    rules: {
        username: (values) =>
            values.source === 'directory' ? missing(values.username, t('member.missingUsername')) : null,
    },
    save: async (values) => {
        const { can } = props.member;
        const answer = await api.value.updateMemberAccount(props.member.id, {
            ...(can.changeSource
                ? { source: values.source, username: values.source === 'directory' ? values.username.trim() : null }
                : {}),
            ...(can.setAdministrator ? { isAdministrator: values.isAdministrator } : {}),
        });
        await changed(props.member);
        showLink(answer.resetUrl ?? null);
    },
});

function showLink(url: string | null): void {
    if (url !== null) {
        passwordLink.value = url;
        isLinkOpen.value = true;
    }
}

async function sendPasswordLink(): Promise<void> {
    const answer = await api.value.sendPasswordLink(props.member.id);
    showLink(answer.url);

    if (answer.isMailed) {
        succeed(t('member.passwordMailed', { email: props.member.user.email }));
    }
}

async function resetTwoFactor(): Promise<void> {
    await api.value.resetMemberTwoFactor(props.member.id);
    await changed(props.member, 'member.twoFactorReset');
}

async function endSession(id: string | null): Promise<void> {
    await api.value.endMemberSession(props.member.id, id);
    await changed(props.member, 'member.sessionsEnded');
}
</script>

<template>
    <div class="space-y-6">
        <ResultNote v-if="member.isLastLocalAdministrator" status="ok" :text="t('member.lastAdministrator')">
            <p class="max-w-prose text-ink-2">{{ t('member.lastAdministratorText') }}</p>
        </ResultNote>
        <FormShell
            v-if="member.can.changeSource || member.can.setAdministrator"
            :form="form"
            :action="t('common.save')"
            is-page
        >
            <FormSection v-if="member.can.changeSource" :title="t('source.title')" :text="t('source.text')">
                <SourceChoice
                    :id="fieldId(form.id, 'source')"
                    v-model="form.values.source"
                    :available="member.sources"
                    :error="form.errors.source"
                />
                <TextField
                    v-if="form.values.source === 'directory'"
                    :id="fieldId(form.id, 'username')"
                    v-model="form.values.username"
                    :label="t('field.username')"
                    :hint="t('member.usernameHint')"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    :error="form.errors.username"
                />
                <p
                    v-if="form.values.source !== member.source"
                    class="max-w-prose rounded-md bg-accent-wash px-4 py-3"
                    role="status"
                >
                    {{ t(`source.${form.values.source}Switch`) }}
                </p>
            </FormSection>
            <FormSection
                v-if="member.can.setAdministrator"
                :title="t('member.administrator')"
                :text="t('member.administratorText')"
            >
                <CheckField
                    :id="fieldId(form.id, 'isAdministrator')"
                    v-model="form.values.isAdministrator"
                    :label="t('member.administratorLabel')"
                    :hint="t('member.administratorHint')"
                />
                <p v-if="form.errors.isAdministrator" class="text-critical">{{ form.errors.isAdministrator }}</p>
            </FormSection>
        </FormShell>
        <section class="card">
            <FormSection
                v-if="member.can.manageAccount"
                :title="t('member.protection')"
                :text="t('member.protectionText')"
            >
                <div class="divide-y divide-line">
                    <ActionRow
                        v-if="member.source === 'local' && !member.isPending"
                        :title="t('field.password')"
                        :text="t('member.passwordText')"
                    >
                        <ActionButton class="btn" :run="sendPasswordLink">
                            {{ t('member.passwordLink') }}
                        </ActionButton>
                    </ActionRow>
                    <ActionRow
                        :title="t('member.twoFactor')"
                        :text="t(member.hasTwoFactor ? 'member.twoFactorOnText' : 'member.twoFactorOffText')"
                    >
                        <button v-if="member.hasTwoFactor" type="button" class="btn" @click="isResetting = true">
                            {{ t('member.twoFactorResetAction') }}
                        </button>
                    </ActionRow>
                </div>
            </FormSection>
            <FormSection :title="t('session.title')" :text="t('session.text')">
                <SessionList :sessions="member.sessions" :end="endSession" />
                <ActionButton v-if="member.sessions.length > 1" class="btn" :run="() => endSession(null)">
                    {{ t('session.endAll') }}
                </ActionButton>
            </FormSection>
        </section>
        <AppDialog
            v-model:open="isLinkOpen"
            :title="t('member.passwordLinkTitle')"
            :description="t('member.passwordLinkText')"
        >
            <CopyValue :label="t('member.passwordLinkLabel')" :value="passwordLink" />
        </AppDialog>
        <ConfirmDialog
            v-model:open="isResetting"
            :title="t('member.twoFactorResetQuestion', { name: member.user.name })"
            :text="t('member.twoFactorResetText')"
            :action="t('member.twoFactorResetAction')"
            :run="resetTwoFactor"
        />
    </div>
</template>

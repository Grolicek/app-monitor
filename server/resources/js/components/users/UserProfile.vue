<script setup lang="ts">
import { ref } from 'vue';
import type { MemberDetail } from '@/api/types';
import ActionButton from '@/components/ui/ActionButton.vue';
import ActionRow from '@/components/ui/ActionRow.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FactList from '@/components/ui/FactList.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useMemberActions } from '@/composables/useMemberActions';
import { useNotice } from '@/composables/useNotice';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { emailProblem, missing } from '@/lib/rules';

const props = defineProps<{ member: MemberDetail }>();
const { t, format } = useText();
const { user, mailEnabled } = useSession();
const { succeed } = useNotice();
const { api, changed, setBlocked, remove } = useMemberActions();
const isBlocking = ref(false);
const isRemoving = ref(false);
const invitation = ref<string | null>(null);
const isOwnRow = props.member.user.id === user.value?.id;
const canEdit = props.member.can.manageAccount && props.member.source === 'local';
const form = useForm({
    values: { name: props.member.user.name, email: props.member.user.email },
    rules: {
        name: (values) => missing(values.name, t('field.missingName')),
        email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
    },
    save: async (values) => {
        await api.value.updateMemberAccount(props.member.id, { name: values.name.trim(), email: values.email.trim() });
        await changed(props.member);
    },
});

function facts() {
    const { account } = props.member;

    return [
        { label: t('member.user'), value: canEdit ? null : props.member.user.name },
        { label: t('field.email'), value: canEdit ? null : props.member.user.email },
        { label: t('field.username'), value: account.username },
        { label: t('member.source'), value: t(`source.${props.member.source}`) },
        {
            label: t('member.lastSeen'),
            value: props.member.lastSeenAt === null ? t('common.never') : format.value.moment(props.member.lastSeenAt),
        },
        { label: t('member.createdAt'), value: format.value.moment(account.createdAt) },
        {
            label: t('member.syncedAt'),
            value: account.directorySyncedAt === null ? null : format.value.moment(account.directorySyncedAt),
        },
        { label: t('member.workspaces'), value: account.workspaces?.join(', ') ?? null },
    ].flatMap((fact) => (fact.value === null ? [] : [{ label: fact.label, value: fact.value }]));
}

async function inviteAgain(): Promise<void> {
    const { name, email } = props.member.user;
    const answer = await api.value.createMember({
        name,
        email,
        role: props.member.role,
        source: props.member.source,
    });
    invitation.value = answer.inviteUrl;

    if (answer.isMailed) {
        succeed(t('member.mailed', { email }));
    }
}
</script>

<template>
    <div class="space-y-6">
        <section v-if="member.isPending" class="card p-5 md:p-6">
            <ActionRow :title="t('member.pendingTitle')" :text="t('member.pendingText')">
                <ActionButton class="btn" :run="inviteAgain">
                    {{ t(mailEnabled ? 'member.mailAgain' : 'member.newLink') }}
                </ActionButton>
            </ActionRow>
            <CopyValue v-if="invitation" class="mt-5" :label="t('member.link')" :value="invitation" />
            <p v-if="invitation" class="mt-3 max-w-prose text-sm text-ink-2">{{ t('member.linkText') }}</p>
        </section>
        <FormShell v-if="canEdit" :form="form" :action="t('common.save')" is-page>
            <FormSection :title="t('member.person')" :text="t('member.personText')">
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
            </FormSection>
        </FormShell>
        <section class="card">
            <FormSection
                :title="t('member.account')"
                :text="canEdit ? undefined : t(member.source === 'local' ? 'member.sharedText' : 'member.managedText')"
            >
                <FactList :facts="facts()" is-bare />
            </FormSection>
        </section>
        <section v-if="!isOwnRow && member.can.remove" class="card">
            <FormSection :title="t('member.danger')" :text="t('member.dangerText')">
                <div class="divide-y divide-line">
                    <ActionRow
                        v-if="!member.isPending"
                        :title="t(member.isBlocked ? 'member.unblock' : 'member.block')"
                        :text="t(member.isBlocked ? 'member.unblockText' : 'member.blockText')"
                    >
                        <ActionButton v-if="member.isBlocked" class="btn" :run="() => setBlocked(member, false)">
                            {{ t('member.unblock') }}
                        </ActionButton>
                        <button v-else type="button" class="btn btn-danger" @click="isBlocking = true">
                            {{ t('member.block') }}
                        </button>
                    </ActionRow>
                    <ActionRow :title="t('member.removeTitle')" :text="t('member.removeText')">
                        <button type="button" class="btn btn-danger" @click="isRemoving = true">
                            {{ t('member.remove') }}
                        </button>
                    </ActionRow>
                </div>
            </FormSection>
        </section>
        <ConfirmDialog
            v-model:open="isBlocking"
            :title="t('member.blockQuestion', { name: member.user.name })"
            :text="t('member.blockText')"
            :action="t('member.block')"
            :run="() => setBlocked(member, true)"
        />
        <ConfirmDialog
            v-model:open="isRemoving"
            :title="t('member.removeQuestion', { name: member.user.name })"
            :text="t('member.removeText')"
            :action="t('member.remove')"
            :run="() => remove(member)"
        />
    </div>
</template>

<script setup lang="ts">
import type { MemberDetail } from '@/api/types';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useMemberActions } from '@/composables/useMemberActions';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import NotificationFields from './NotificationFields.vue';

const props = defineProps<{ member: MemberDetail }>();
const { t } = useText();
const { mailEnabled } = useSession();
const { api, changed } = useMemberActions();
const form = useForm({
    values: { notifications: props.member.notifications },
    save: async (values) => {
        await api.value.updateMember(props.member.id, { notifications: values.notifications });
        await changed(props.member);
    },
});

function hint(): string {
    if (!mailEnabled.value) {
        return t('personal.noMail');
    }

    return t(props.member.account.isEmailConfirmed ? 'personal.enabledHint' : 'personal.unconfirmedFor', {
        email: props.member.user.email,
    });
}
</script>

<template>
    <FormShell :form="form" :action="t('common.save')" is-page>
        <FormSection :title="t('personal.title')" :text="t('personal.forUserText')">
            <NotificationFields
                v-model="form.values.notifications"
                :label="t('personal.enabledFor')"
                :hint="hint()"
                :enabled-id="fieldId(form.id, 'notifications.isEnabled')"
                :severity-id="fieldId(form.id, 'notifications.minimumSeverity')"
                :projects-id="fieldId(form.id, 'notifications.projectIds')"
                :projects-error="form.errors['notifications.projectIds']"
                :only="member.projectIds"
            />
        </FormSection>
    </FormShell>
</template>

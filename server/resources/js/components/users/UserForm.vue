<script setup lang="ts">
import type { InvitedMember, Member, PersonalNotifications, Role } from '@/api/types';
import ScopeField from '@/components/settings/ScopeField.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useRefresh } from '@/composables/useRefresh';
import { useSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import NotificationFields from './NotificationFields.vue';
import { emailProblem, missing } from '@/lib/rules';

const props = defineProps<{ member: Member | null }>();
const emit = defineEmits<{ invited: [member: InvitedMember]; saved: [member: Member] }>();
const ROLES: Role[] = ['member', 'viewer', 'owner'];
const { t } = useText();
const { api } = useWorkspace();
const { mailEnabled } = useSession();
const { refresh } = useRefresh();
const DEFAULT_NOTIFICATIONS: PersonalNotifications = {
    isEnabled: false,
    minimumSeverity: 'critical',
    projectIds: null,
};

function within(access: number[] | null, wanted: number[] | null): number[] | null {
    return access === null || wanted === null ? wanted : wanted.filter((id) => access.includes(id));
}

const form = useForm({
    values: {
        name: '',
        email: '',
        role: props.member?.role ?? 'member',
        projectIds: props.member?.projectIds ?? null,
        notifications: props.member?.notifications ?? DEFAULT_NOTIFICATIONS,
    },
    rules:
        props.member === null
            ? {
                  name: (values) => missing(values.name, t('field.missingName')),
                  email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
              }
            : {},
    save: async (values) => {
        const projectIds = values.role === 'owner' ? null : values.projectIds;
        const access = {
            role: values.role,
            projectIds,
            notifications: {
                ...values.notifications,
                projectIds: within(projectIds, values.notifications.projectIds),
            },
        };

        if (props.member === null) {
            const answer = await api.value.createMember({
                name: values.name.trim(),
                email: values.email.trim(),
                ...access,
            });
            await refresh('members');
            emit('invited', answer);
        } else {
            await api.value.updateMember(props.member.id, access);
            await refresh('members');
            emit('saved', props.member);
        }
    },
});
</script>

<template>
    <FormShell :form="form" :action="t(member ? 'common.save' : mailEnabled ? 'member.create' : 'member.createLink')">
        <template v-if="member === null">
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
        </template>
        <ChoiceField
            :id="fieldId(form.id, 'role')"
            v-model="form.values.role"
            :legend="t('member.role')"
            :choices="ROLES.map((role) => ({ value: role, label: t(`role.${role}`), hint: t(`role.${role}Hint`) }))"
            :error="form.errors.role"
        />
        <ScopeField
            v-if="form.values.role !== 'owner'"
            :id="fieldId(form.id, 'projectIds')"
            v-model="form.values.projectIds"
            :legend="t('member.accessQuestion')"
            lists="projects"
            :error="form.errors.projectIds"
        />
        <NotificationFields
            v-model="form.values.notifications"
            class="border-t border-line pt-6"
            :label="t('personal.enabledFor')"
            :enabled-id="fieldId(form.id, 'notifications.isEnabled')"
            :severity-id="fieldId(form.id, 'notifications.minimumSeverity')"
            :projects-id="fieldId(form.id, 'notifications.projectIds')"
            :projects-error="form.errors['notifications.projectIds']"
            :only="form.values.role === 'owner' ? null : form.values.projectIds"
        />
    </FormShell>
</template>

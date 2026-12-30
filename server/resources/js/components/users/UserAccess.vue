<script setup lang="ts">
import type { MemberDetail } from '@/api/types';
import FormShell from '@/components/ui/FormShell.vue';
import { useForm } from '@/composables/useForm';
import { useMemberActions } from '@/composables/useMemberActions';
import { useText } from '@/i18n';
import { accessOf } from '@/lib/access';
import AccessFields from './AccessFields.vue';

const props = defineProps<{ member: MemberDetail }>();
const { t } = useText();
const { api, changed } = useMemberActions();
const form = useForm({
    values: { role: props.member.role, projectIds: props.member.projectIds },
    save: async (values) => {
        const access = accessOf({ ...values, notifications: props.member.notifications });
        await api.value.updateMember(props.member.id, access);
        await changed(props.member);
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('common.save')" is-page>
        <AccessFields
            v-model:role="form.values.role"
            v-model:project-ids="form.values.projectIds"
            :form-id="form.id"
            :errors="form.errors"
        />
    </FormShell>
</template>

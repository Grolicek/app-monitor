<script setup lang="ts">
import { computed } from 'vue';
import { workspaceApi } from '@/api/endpoints';
import type { OwnNotifications, PersonalNotifications } from '@/api/types';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import NotificationFields from '@/components/users/NotificationFields.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';

const props = defineProps<{ settings: OwnNotifications; slug: string }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = useText();
const { succeed } = useNotice();
const { user } = useSession();
const hint = computed(() => {
    if (!props.settings.isMailReady) {
        return 'personal.noMail';
    }

    return user.value?.isEmailConfirmed === true ? 'personal.enabledHint' : 'personal.unconfirmed';
});
const form = useForm<PersonalNotifications>({
    values: {
        isEnabled: props.settings.isEnabled,
        minimumSeverity: props.settings.minimumSeverity,
        projectIds: props.settings.projectIds,
    },
    save: async (values) => {
        await workspaceApi(props.slug).updateOwnNotifications(values);
        succeed(t('personal.saved'));
        emit('saved');
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('common.save')" is-page>
        <FormSection :title="t('personal.title')" :text="t('personal.ownText')">
            <NotificationFields
                v-model="form.values"
                :label="t('personal.enabled')"
                :hint="t(hint, { email: settings.email })"
                :enabled-id="fieldId(form.id, 'isEnabled')"
                :severity-id="fieldId(form.id, 'minimumSeverity')"
                :projects-id="fieldId(form.id, 'projectIds')"
                :projects-error="form.errors.projectIds"
                :workspace="slug"
            />
        </FormSection>
    </FormShell>
</template>

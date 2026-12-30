<script setup lang="ts">
import type { Locale, WorkspaceSettings } from '@/api/types';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { loadSession } from '@/composables/useSession';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';
import { timeZones } from '@/lib/zones';

const props = defineProps<{ settings: WorkspaceSettings }>();
const { t } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const form = useForm({
    values: {
        name: props.settings.name,
        locale: props.settings.locale as string,
        timezone: props.settings.timezone,
        digestTime: props.settings.digestTime,
    },
    rules: {
        name: (values) => missing(values.name, t('setup.missingWorkspace')),
        digestTime: (values) => missing(values.digestTime, t('workspace.missingDigest')),
    },
    save: async (values) => {
        await api.value.updateSettings({ ...values, name: values.name.trim(), locale: values.locale as Locale });
        await Promise.all([refresh('settings'), loadSession()]);
        succeed(t('workspace.saved'));
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('common.save')" is-page>
        <FormSection :title="t('workspace.identity')" :text="t('workspace.identityText')">
            <TextField
                :id="fieldId(form.id, 'name')"
                v-model="form.values.name"
                :label="t('setup.workspace')"
                autocomplete="off"
                :error="form.errors.name"
            />
        </FormSection>
        <FormSection :title="t('workspace.messages')" :text="t('workspace.messagesText')">
            <SelectField
                :id="fieldId(form.id, 'locale')"
                v-model="form.values.locale"
                :label="t('workspace.locale')"
                :hint="t('workspace.localeHint')"
                width="short"
                :options="[
                    { value: 'en', label: 'English' },
                    { value: 'sk', label: 'Slovenčina' },
                ]"
                :error="form.errors.locale"
            />
            <SelectField
                :id="fieldId(form.id, 'timezone')"
                v-model="form.values.timezone"
                :label="t('workspace.timezone')"
                :options="timeZones(settings.timezone)"
                :error="form.errors.timezone"
            />
            <TextField
                :id="fieldId(form.id, 'digestTime')"
                v-model="form.values.digestTime"
                :label="t('workspace.digest')"
                :hint="t('workspace.digestHint')"
                type="time"
                width="code"
                :error="form.errors.digestTime"
            />
        </FormSection>
    </FormShell>
</template>

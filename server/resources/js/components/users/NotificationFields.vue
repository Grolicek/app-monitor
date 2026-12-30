<script setup lang="ts">
import type { PersonalNotifications, Severity } from '@/api/types';
import ScopeField from '@/components/settings/ScopeField.vue';
import CheckField from '@/components/ui/CheckField.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import { useText } from '@/i18n';

defineProps<{
    label: string;
    hint?: string;
    enabledId: string;
    severityId: string;
    projectsId: string;
    projectsError?: string;
    workspace?: string;
    only?: number[] | null;
}>();
const settings = defineModel<PersonalNotifications>({ required: true });
const { t } = useText();
</script>

<template>
    <div class="space-y-6">
        <CheckField :id="enabledId" v-model="settings.isEnabled" :label="label" :hint="hint" />
        <template v-if="settings.isEnabled">
            <ChoiceField
                :id="severityId"
                :model-value="settings.minimumSeverity"
                :legend="t('channel.severity')"
                :choices="[
                    { value: 'warning', label: t('channel.severityAll') },
                    { value: 'critical', label: t('channel.severityCritical') },
                ]"
                @update:model-value="settings.minimumSeverity = $event as Severity"
            />
            <ScopeField
                :id="projectsId"
                v-model="settings.projectIds"
                :legend="t('personal.projects')"
                lists="projects"
                :workspace="workspace"
                :only="only"
                :error="projectsError"
            />
        </template>
    </div>
</template>

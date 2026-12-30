<script setup lang="ts">
import { Crown, Eye, Wrench } from '@lucide/vue';
import { computed } from 'vue';
import type { Role } from '@/api/types';
import ScopeField from '@/components/settings/ScopeField.vue';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import FormSection from '@/components/ui/FormSection.vue';
import { fieldId } from '@/composables/useForm';
import { useText } from '@/i18n';

defineProps<{ formId: string; errors: Record<string, string> }>();
const role = defineModel<Role>('role', { required: true });
const projectIds = defineModel<number[] | null>('projectIds', { required: true });
const ICONS = { member: Wrench, viewer: Eye, owner: Crown };
const { t } = useText();
const choices = computed(() =>
    (['viewer', 'member', 'owner'] as const).map((value) => ({
        value,
        label: t(`role.${value}`),
        hint: t(`role.${value}Hint`),
        icon: ICONS[value],
    })),
);
</script>

<template>
    <FormSection :title="t('member.roleName')" :text="t('member.roleText')">
        <ChoiceCards
            :id="fieldId(formId, 'role')"
            :model-value="role"
            :legend="t('member.role')"
            hides-legend
            :choices="choices"
            :error="errors.role"
            @update:model-value="role = $event as Role"
        />
    </FormSection>
    <FormSection :title="t('member.access')" :text="t('member.accessText')">
        <p v-if="role === 'owner'" class="text-ink-2">{{ t('member.ownerAccess') }}</p>
        <ScopeField
            v-else
            :id="fieldId(formId, 'projectIds')"
            v-model="projectIds"
            :legend="t('member.accessQuestion')"
            lists="projects"
            :error="errors.projectIds"
        />
    </FormSection>
</template>

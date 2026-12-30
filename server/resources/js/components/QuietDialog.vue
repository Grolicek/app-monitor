<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { computed } from 'vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import FormShell from '@/components/ui/FormShell.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const props = defineProps<{ environmentId: number; isQuiet: boolean }>();
const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const { slug, api } = useWorkspace();
const { succeed } = useNotice();
const queryClient = useQueryClient();
const choices = computed(() =>
    ['15', '60', '240', '1440', ...(props.isQuiet ? ['0'] : [])].map((value) => ({
        value,
        label: t(`quiet.for.${value}`),
    })),
);
const form = useForm({
    values: { minutes: '60' },
    save: async (values) => {
        await api.value.quietEnvironment(props.environmentId, Number(values.minutes));
        await queryClient.invalidateQueries({ queryKey: [slug.value, 'environment', props.environmentId] });
        succeed(t(values.minutes === '0' ? 'quiet.ended' : 'quiet.started'));
        isOpen.value = false;
    },
});
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="t('quiet.title')" :description="t('quiet.text')">
        <FormShell :form="form" :action="t('common.save')">
            <ChoiceField
                :id="fieldId(form.id, 'minutes')"
                v-model="form.values.minutes"
                :legend="t('quiet.legend')"
                :choices="choices"
            />
            <template #secondary
                ><button type="button" class="btn btn-quiet" @click="isOpen = false">
                    {{ t('common.cancel') }}
                </button></template
            >
        </FormShell>
    </AppDialog>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import { useProblemActions } from '@/composables/useProblemActions';
import { useText } from '@/i18n';

const props = defineProps<{ problemId: number; title: string }>();
const isOpen = defineModel<boolean>('open', { required: true });
const UNTIL_UNMUTED = 'forever';
const durations = ['60', '240', '1440', '10080', UNTIL_UNMUTED];
const { t } = useText();
const { mute, isRunning } = useProblemActions();
const choice = ref('240');

async function submit(): Promise<void> {
    if (await mute(props.problemId, choice.value === UNTIL_UNMUTED ? null : Number(choice.value))) {
        isOpen.value = false;
    }
}
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="t('mute.title')" :description="title">
        <form class="space-y-6" @submit.prevent="submit">
            <ChoiceField
                id="mute-duration"
                v-model="choice"
                :legend="t('mute.legend')"
                :hint="t('mute.hint')"
                :choices="durations.map((value) => ({ value, label: t(`mute.for.${value}`) }))"
            />
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary" :aria-busy="isRunning">{{ t('problem.mute') }}</button>
                <button type="button" class="btn btn-quiet" @click="isOpen = false">{{ t('common.cancel') }}</button>
            </div>
        </form>
    </AppDialog>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useText } from '@/i18n';
import AppDialog from './AppDialog.vue';

const props = defineProps<{ title: string; text: string; action: string; run: () => Promise<void> }>();
const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const isRunning = ref(false);
const hasFailed = ref(false);

async function confirm(): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;
    hasFailed.value = false;

    try {
        await props.run();
        isOpen.value = false;
    } catch {
        hasFailed.value = true;
    } finally {
        isRunning.value = false;
    }
}
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="title" :description="text">
        <p v-if="hasFailed" class="mb-4 font-medium text-critical" role="alert">{{ t('form.failed') }}</p>
        <div class="flex flex-wrap gap-3">
            <button type="button" class="btn btn-danger" :aria-busy="isRunning" @click="confirm">{{ action }}</button>
            <button type="button" class="btn btn-quiet" @click="isOpen = false">{{ t('common.cancel') }}</button>
        </div>
    </AppDialog>
</template>

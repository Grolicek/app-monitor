<script setup lang="ts">
import { ref } from 'vue';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';
import { atVisiblePace } from '@/lib/pace';
import AppDialog from './AppDialog.vue';

const props = defineProps<{
    title: string;
    text: string;
    action: string;
    run: () => Promise<void>;
    isSafe?: boolean;
}>();
const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const isRunning = ref(false);
const problem = ref('');

async function confirm(): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;
    problem.value = '';

    try {
        await atVisiblePace(props.run());
        isOpen.value = false;
    } catch (error) {
        problem.value = failureText(error, t('form.failed'));
    } finally {
        isRunning.value = false;
    }
}
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="title" :description="text">
        <p v-if="problem" class="mb-4 font-medium text-critical" role="alert">{{ problem }}</p>
        <div class="form-actions">
            <button
                type="button"
                class="btn"
                :class="isSafe ? 'btn-primary' : 'btn-danger'"
                :aria-busy="isRunning"
                @click="confirm"
            >
                {{ action }}
            </button>
            <button type="button" class="btn btn-quiet" @click="isOpen = false">{{ t('common.cancel') }}</button>
        </div>
    </AppDialog>
</template>

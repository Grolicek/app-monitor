<script setup lang="ts">
import { computed } from 'vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import { useLeaveQuestion } from '@/composables/useLeaveGuard';
import { useText } from '@/i18n';

const { t } = useText();
const { waiting, answer } = useLeaveQuestion();
const isOpen = computed({
    get: () => waiting.value !== null,
    set: (value) => {
        if (!value) {
            answer(false);
        }
    },
});
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="t('form.leaveTitle')" :description="t('form.leaveText')">
        <div class="flex flex-wrap gap-3">
            <button type="button" class="btn btn-primary" @click="answer(false)">{{ t('form.stay') }}</button>
            <button type="button" class="btn btn-danger" @click="answer(true)">{{ t('form.leave') }}</button>
        </div>
    </AppDialog>
</template>

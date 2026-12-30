<script setup lang="ts">
import { ref } from 'vue';
import ActionRow from '@/components/ui/ActionRow.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import { useText } from '@/i18n';

defineProps<{ text: string; warning: string; renew: () => Promise<void> }>();
const { t } = useText();
const isAsking = ref(false);
</script>

<template>
    <div>
        <ActionRow :title="t('connect.token')" :text="text">
            <button type="button" class="btn" @click="isAsking = true">{{ t('environment.renewToken') }}</button>
        </ActionRow>
        <ConfirmDialog
            v-model:open="isAsking"
            :title="t('environment.renewQuestion')"
            :text="warning"
            :action="t('environment.renewToken')"
            :run="renew"
        />
    </div>
</template>

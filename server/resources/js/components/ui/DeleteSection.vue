<script setup lang="ts">
import { ref } from 'vue';
import ActionRow from './ActionRow.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import FormSection from './FormSection.vue';

/** The last card of a page. It removes the whole record after a question. */
defineProps<{ title: string; text: string; action: string; question: string; run: () => Promise<void> }>();
const isAsking = ref(false);
</script>

<template>
    <section class="card">
        <FormSection :title="title">
            <ActionRow :title="action" :text="text">
                <button type="button" class="btn btn-danger" @click="isAsking = true">{{ action }}</button>
            </ActionRow>
        </FormSection>
        <ConfirmDialog v-model:open="isAsking" :title="question" :text="text" :action="action" :run="run" />
    </section>
</template>

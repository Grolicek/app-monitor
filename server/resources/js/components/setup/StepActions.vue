<script setup lang="ts">
import { useSetup } from '@/composables/useSetup';
import { useText } from '@/i18n';
import { placeAfter } from '@/lib/setupSteps';
import ActionButton from '@/components/ui/ActionButton.vue';
import { computed } from 'vue';

/** The way on without saving. A finished step continues, and one that may wait is skipped. */
const props = defineProps<{ step: string; isDone?: boolean }>();
const { t } = useText();
const { steps, skip } = useSetup();
const current = computed(() => steps.value.find(({ key }) => key === props.step));
</script>

<template>
    <RouterLink
        v-if="isDone || current?.state === 'done'"
        :to="placeAfter(step)"
        class="btn"
        :class="isDone ? 'btn-primary' : undefined"
        >{{ t('setup.continue') }}</RouterLink
    >
    <ActionButton v-else-if="current && !current.isRequired" class="btn" :run="() => skip(step)">{{
        t('setup.skip')
    }}</ActionButton>
</template>

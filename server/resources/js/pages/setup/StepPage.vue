<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import PageFrame from '@/components/ui/PageFrame.vue';
import { provideWorkspace } from '@/composables/useWorkspace';
import { homeWorkspace } from '@/composables/useSession';
import { useText } from '@/i18n';
import { SETUP_STEPS } from '@/lib/setupSteps';

const { t } = useText();
const route = useRoute();
const step = computed(() => SETUP_STEPS.find(({ key }) => key === route.params.step));

provideWorkspace(() => homeWorkspace() ?? '');
</script>

<template>
    <PageFrame v-if="step" :title="t(`setup.step.${step.key}`)" :text="t(`setup.text.${step.key}`)">
        <component :is="step.page" :key="step.key" />
    </PageFrame>
</template>

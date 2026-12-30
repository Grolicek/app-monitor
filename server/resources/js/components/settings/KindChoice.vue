<script setup lang="ts">
import { computed } from 'vue';
import type { ModuleForm } from '@/api/types';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import { useText } from '@/i18n';
import { kindIcon } from '@/lib/moduleStates';
import { humanize } from '@/lib/words';

const props = defineProps<{ id: string; legend: string; modules: ModuleForm[]; error?: string }>();
const type = defineModel<string>({ required: true });
const { known } = useText();
const choices = computed(() =>
    props.modules.map(({ key }) => ({
        value: key,
        label: known(`module.name.${key}`, humanize(key)),
        hint: known(`module.about.${key}`, ''),
        icon: kindIcon(key),
    })),
);
</script>

<template>
    <ChoiceCards :id="id" v-model="type" :legend="legend" hides-legend :choices="choices" :error="error" />
</template>

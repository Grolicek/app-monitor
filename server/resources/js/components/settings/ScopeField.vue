<script setup lang="ts">
import { computed } from 'vue';
import FieldError from '@/components/ui/FieldError.vue';
import { usePolling } from '@/composables/usePolling';
import { useText } from '@/i18n';

const props = defineProps<{ id: string; legend: string; lists: 'projects' | 'environments'; error?: string }>();
const chosen = defineModel<number[] | null>({ required: true });
const { t } = useText();
const projects = usePolling({ key: ['projects'], load: (api, signal) => api.projects(signal), every: false });
const options = computed(() =>
    (projects.data.value ?? []).flatMap((project) =>
        props.lists === 'projects'
            ? [{ id: project.id, label: project.name }]
            : project.environments.map((environment) => ({
                  id: environment.environmentId,
                  label: `${project.name} ${environment.environmentName}`,
              })),
    ),
);

function toggle(option: number): void {
    const current = chosen.value ?? [];
    chosen.value = current.includes(option) ? current.filter((entry) => entry !== option) : [...current, option];
}
</script>

<template>
    <fieldset :aria-invalid="error ? true : undefined">
        <legend class="font-medium">{{ legend }}</legend>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <div class="mt-2 space-y-2">
            <div class="flex gap-3">
                <input
                    :id="id"
                    type="radio"
                    :name="id"
                    class="mt-0.5 size-5 flex-none accent-ink"
                    :checked="chosen === null"
                    @change="chosen = null"
                />
                <label :for="id">{{ t(`scope.all.${lists}`) }}</label>
            </div>
            <div class="flex gap-3">
                <input
                    :id="`${id}-some`"
                    type="radio"
                    :name="id"
                    class="mt-0.5 size-5 flex-none accent-ink"
                    :checked="chosen !== null"
                    @change="chosen = chosen ?? []"
                />
                <label :for="`${id}-some`">{{ t('scope.some') }}</label>
            </div>
            <ul v-if="chosen !== null" class="space-y-2 pl-8">
                <li v-for="option in options" :key="option.id" class="flex gap-3">
                    <input
                        :id="`${id}-${option.id}`"
                        type="checkbox"
                        class="mt-0.5 size-5 flex-none accent-ink"
                        :checked="chosen.includes(option.id)"
                        @change="toggle(option.id)"
                    />
                    <label :for="`${id}-${option.id}`">{{ option.label }}</label>
                </li>
            </ul>
        </div>
    </fieldset>
</template>

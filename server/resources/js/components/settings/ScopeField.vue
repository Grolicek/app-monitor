<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query';
import { computed } from 'vue';
import { workspaceApi } from '@/api/endpoints';
import CheckList from '@/components/ui/CheckList.vue';
import FieldError from '@/components/ui/FieldError.vue';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const props = defineProps<{
    id: string;
    legend: string;
    lists: 'projects' | 'environments';
    error?: string;
    workspace?: string;
    only?: number[] | null;
}>();
const chosen = defineModel<number[] | null>({ required: true });
const { t } = useText();
const { slug } = useWorkspace();
const place = computed(() => props.workspace ?? slug.value);
const projects = useQuery({
    queryKey: computed(() => [place.value, 'projects']),
    queryFn: ({ signal }) => workspaceApi(place.value).projects(signal),
});

function isOffered(project: { id: number }): boolean {
    return (props.only ?? null) === null || props.only?.includes(project.id) === true;
}

const options = computed(() =>
    (projects.data.value ?? []).filter(isOffered).flatMap((project) =>
        props.lists === 'projects'
            ? [{ id: project.id, label: project.name }]
            : project.environments.map((environment) => ({
                  id: environment.environmentId,
                  label: `${project.name} ${environment.environmentName}`,
              })),
    ),
);
</script>

<template>
    <fieldset :aria-invalid="error ? true : undefined">
        <legend class="font-medium">{{ legend }}</legend>
        <FieldError v-if="error" :id="`${id}-error`" :text="error" />
        <div class="choices mt-2 max-w-md">
            <div class="choice">
                <input
                    :id="id"
                    type="radio"
                    :name="id"
                    class="tick"
                    :checked="chosen === null"
                    @change="chosen = null"
                />
                <label :for="id">{{ t(`scope.all.${lists}`) }}</label>
            </div>
            <div class="choice">
                <input
                    :id="`${id}-some`"
                    type="radio"
                    :name="id"
                    class="tick"
                    :checked="chosen !== null"
                    @change="chosen = chosen ?? []"
                />
                <label :for="`${id}-some`">{{ t('scope.some') }}</label>
            </div>
        </div>
        <CheckList
            v-if="chosen !== null"
            :id="`${id}-list`"
            v-model="chosen"
            class="mt-2"
            :options="options"
            :label="t('scope.some')"
        />
    </fieldset>
</template>

<script setup lang="ts">
export interface CheckOption {
    id: number;
    label: string;
}

const props = defineProps<{ id: string; options: CheckOption[]; label?: string }>();
const chosen = defineModel<number[]>({ required: true });

function idOf(option: CheckOption, index: number): string {
    return index === 0 ? props.id : `${props.id}-${option.id}`;
}
</script>

<template>
    <div class="choices max-h-64 max-w-md" role="group" :aria-label="label">
        <div v-for="(option, index) in options" :key="option.id" class="choice">
            <input :id="idOf(option, index)" v-model="chosen" type="checkbox" :value="option.id" class="tick" />
            <label :for="idOf(option, index)">{{ option.label }}</label>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import type { UpdateRun, UpdateStep } from '@/api/types';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useText } from '@/i18n';

const STEPS: UpdateStep[] = ['download', 'backup', 'prepare', 'switch', 'verify'];
const props = defineProps<{ run: UpdateRun }>();
const { t } = useText();
const position = computed(() => (props.run.step === null ? -1 : STEPS.indexOf(props.run.step)));

function stateOf(index: number): 'done' | 'current' | 'waiting' {
    if (index < position.value) {
        return 'done';
    }

    return index === position.value ? 'current' : 'waiting';
}
</script>

<template>
    <ol class="space-y-3">
        <li
            v-for="(step, index) in STEPS"
            :key="step"
            class="flex items-start gap-3"
            :class="stateOf(index) === 'waiting' ? 'text-ink-2' : undefined"
            :aria-current="stateOf(index) === 'current' ? 'step' : undefined"
        >
            <StatusGlyph v-if="stateOf(index) === 'done'" status="ok" :size="18" class="mt-0.5" />
            <span v-else class="step-mark" :data-state="stateOf(index)" aria-hidden="true" />
            <span>
                <span class="block" :class="stateOf(index) === 'current' ? 'font-semibold' : undefined">{{
                    t(`updates.step.${step}`)
                }}</span>
                <span v-if="stateOf(index) === 'current'" class="block text-sm text-ink-2">{{
                    t(`updates.stepText.${step}`)
                }}</span>
            </span>
        </li>
    </ol>
</template>

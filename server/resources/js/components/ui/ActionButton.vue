<script setup lang="ts">
import { computed } from 'vue';
import { useAction } from '@/composables/useAction';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';

/** A press shows that it works, then a tick or a cross. The texts say more than the mark where that helps. */
const props = defineProps<{ run: () => Promise<unknown>; doneText?: string; failedText?: string }>();
const { t } = useText();
const { fail } = useNotice();
const { state, start } = useAction(
    () => props.run(),
    (error) => {
        if (props.failedText === undefined) {
            fail(failureText(error, t('form.failed')));
        }
    },
);
const result = computed(() => {
    if (state.value === 'done') {
        return props.doneText;
    }

    return state.value === 'failed' ? props.failedText : undefined;
});
const spoken = computed(() => {
    if (state.value === 'running') {
        return t('common.working');
    }

    return state.value === 'idle' ? '' : (result.value ?? t(`common.${state.value}`));
});
</script>

<template>
    <button
        type="button"
        class="action"
        :data-state="state"
        :aria-busy="state === 'running' ? true : undefined"
        @click="start"
    >
        <svg v-if="state === 'done'" class="action-mark" viewBox="0 0 16 16" aria-hidden="true">
            <path d="m3 8.500 3.200 3.200L13 4.500" pathLength="1" />
        </svg>
        <svg v-else-if="state === 'failed'" class="action-mark" viewBox="0 0 16 16" aria-hidden="true">
            <path d="m4 4 8 8M12 4l-8 8" pathLength="1" />
        </svg>
        <span class="action-label" :class="result ? 'has-result' : undefined"
            ><template v-if="result">{{ result }}</template
            ><slot v-else
        /></span>
        <span class="sr-only" role="status">{{ spoken }}</span>
    </button>
</template>

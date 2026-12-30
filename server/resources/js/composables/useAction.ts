import { onScopeDispose, ref } from 'vue';
import { atVisiblePace } from '@/lib/pace';

export type ActionState = 'idle' | 'running' | 'done' | 'failed';

const RESULT_MS = 1800;

/** Runs one press at a time. The work fails when it throws or answers false. */
export function useAction(work: () => Promise<unknown>, explain: (error: unknown) => void = () => undefined) {
    const state = ref<ActionState>('idle');
    let timer: ReturnType<typeof setTimeout> | undefined;

    async function start(): Promise<void> {
        if (state.value === 'running') {
            return;
        }

        clearTimeout(timer);
        state.value = 'running';

        try {
            state.value = (await atVisiblePace(work())) === false ? 'failed' : 'done';
        } catch (error) {
            state.value = 'failed';
            explain(error);
        }

        timer = setTimeout(() => {
            state.value = 'idle';
        }, RESULT_MS);
    }

    onScopeDispose(() => clearTimeout(timer));

    return { state, start };
}

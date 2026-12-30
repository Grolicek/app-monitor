import { onScopeDispose, ref, watch, type Ref } from 'vue';

export function useDebounced(source: Ref<string>, delay: number): Ref<string> {
    const settled = ref(source.value);
    let timer: ReturnType<typeof setTimeout> | undefined;

    watch(source, (value) => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            settled.value = value.trim();
        }, delay);
    });
    onScopeDispose(() => clearTimeout(timer));

    return settled;
}

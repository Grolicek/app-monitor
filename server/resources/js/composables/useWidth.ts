import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

export function useWidth(element: Ref<HTMLElement | undefined>, fallback: number): Readonly<Ref<number>> {
    const width = ref(fallback);
    let observer: ResizeObserver | undefined;

    onMounted(() => {
        observer = new ResizeObserver(([entry]) => {
            width.value = Math.floor(entry?.contentRect.width ?? fallback);
        });

        if (element.value !== undefined) {
            observer.observe(element.value);
        }
    });
    onBeforeUnmount(() => observer?.disconnect());

    return width;
}

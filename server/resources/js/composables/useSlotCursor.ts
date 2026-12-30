import { ref } from 'vue';

export function useSlotCursor(count: () => number) {
    const index = ref<number | null>(null);

    function move(event: PointerEvent): void {
        const area = (event.currentTarget as HTMLElement).getBoundingClientRect();

        if (area.width === 0) {
            return;
        }

        const share = (event.clientX - area.left) / area.width;
        index.value = Math.min(count() - 1, Math.max(0, Math.floor(share * count())));
    }

    function clear(): void {
        index.value = null;
    }

    function step(event: KeyboardEvent): void {
        const last = count() - 1;
        const current = index.value ?? last;
        const targets: Record<string, number> = {
            ArrowLeft: current - 1,
            ArrowDown: current - 1,
            ArrowRight: current + 1,
            ArrowUp: current + 1,
            Home: 0,
            End: last,
        };
        const target = targets[event.key];

        if (target === undefined) {
            return;
        }

        event.preventDefault();
        index.value = Math.min(last, Math.max(0, target));
    }

    function start(): void {
        index.value ??= count() - 1;
    }

    return { index, move, clear, step, start };
}

window.matchMedia ??= (query: string) =>
    ({
        matches: false,
        media: query,
        addEventListener: () => undefined,
        removeEventListener: () => undefined,
    }) as never;
window.ResizeObserver ??= class {
    observe(): void {
        return;
    }
    unobserve(): void {
        return;
    }
    disconnect(): void {
        return;
    }
};
Element.prototype.scrollIntoView = () => undefined;

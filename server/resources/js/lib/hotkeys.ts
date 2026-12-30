export function isTyping(event: KeyboardEvent): boolean {
    const target = event.target;

    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}

export function isDialogOpen(): boolean {
    return document.querySelector('[role="dialog"], [role="alertdialog"], [role="menu"]') !== null;
}

export function letterOf(event: KeyboardEvent): string | null {
    if (event.ctrlKey || event.metaKey || event.altKey || isTyping(event) || isDialogOpen()) {
        return null;
    }

    return event.key.toLowerCase();
}

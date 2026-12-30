export function humanize(value: string): string {
    const words = value
        .replace(/([a-z\d])([A-Z])/g, '$1 $2')
        .replace(/[_-]+/g, ' ')
        .trim()
        .toLowerCase();

    return words === '' ? value : words.charAt(0).toUpperCase() + words.slice(1);
}

function simplify(value: string): string {
    return value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

export function matches(text: string, term: string): boolean {
    const candidate = simplify(text);

    return simplify(term)
        .split(/\s+/)
        .every((word) => candidate.includes(word));
}

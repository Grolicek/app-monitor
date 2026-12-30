export function slovakPlural(amount: number, forms: number): number {
    const absolute = Math.abs(amount);

    if (forms < 3) {
        return absolute === 1 ? 0 : 1;
    }

    if (absolute === 1) {
        return 0;
    }

    return absolute >= 2 && absolute <= 4 ? 1 : 2;
}

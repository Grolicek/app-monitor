const UNITS = ['B', 'kB', 'MB', 'GB', 'TB'];
const STEP = 1000;

export function bytesText(bytes: number): string {
    let value = bytes;
    let unit = 0;

    while (value >= STEP && unit < UNITS.length - 1) {
        value /= STEP;
        unit += 1;
    }

    return `${value < 10 && unit > 0 ? value.toFixed(1) : Math.round(value)}\u00a0${UNITS[unit]}`;
}

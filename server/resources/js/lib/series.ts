import { round } from './strip';

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const TICK_STEPS = [
    10 * MINUTE,
    15 * MINUTE,
    30 * MINUTE,
    HOUR,
    3 * HOUR,
    6 * HOUR,
    12 * HOUR,
    DAY,
    2 * DAY,
    5 * DAY,
    10 * DAY,
];

export function linePath(
    values: (number | null)[],
    maximum: number,
    width: number,
    bottom: number,
    height: number,
): string {
    const slot = width / Math.max(values.length, 1);
    let isDrawing = false;
    let path = '';

    values.forEach((value, index) => {
        if (value === null) {
            isDrawing = false;

            return;
        }

        const x = round((index + 0.5) * slot);
        const y = round(bottom - (value / Math.max(maximum, 1)) * height);
        const isAlone = !isDrawing && (values[index + 1] ?? null) === null;
        path += isAlone ? `M${round(x - 1)} ${y}H${round(x + 1)}` : `${isDrawing ? 'L' : 'M'}${x} ${y}`;
        isDrawing = true;
    });

    return path;
}

function firstTick(from: number, step: number): Date {
    const tick = new Date(from);

    if (step >= DAY) {
        tick.setHours(24, 0, 0, 0);

        return tick;
    }

    const midnight = new Date(from);
    midnight.setHours(0, 0, 0, 0);
    const steps = Math.ceil((from - midnight.getTime()) / step);

    return new Date(midnight.getTime() + steps * step);
}

export function timeTicks(from: number, to: number, wanted: number): Date[] {
    const step = TICK_STEPS.find((candidate) => (to - from) / candidate <= wanted) ?? 10 * DAY;
    const ticks: Date[] = [];
    let tick = firstTick(from, step);
    const lastUseful = to - (to - from) * 0.05;

    while (tick.getTime() < lastUseful) {
        ticks.push(tick);
        tick = new Date(tick.getTime() + step);
    }

    return ticks;
}

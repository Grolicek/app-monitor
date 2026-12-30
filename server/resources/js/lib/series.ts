import { round } from './strip';

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const SCAN_STEP = 5 * MINUTE;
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

function dayTicks(from: number, to: number, days: number): Date[] {
    const ticks: Date[] = [];
    const tick = new Date(from);
    tick.setHours(24, 0, 0, 0);

    while (tick.getTime() < to) {
        ticks.push(new Date(tick));
        tick.setDate(tick.getDate() + days);
        tick.setHours(0, 0, 0, 0);
    }

    return ticks;
}

function clockTicks(from: number, to: number, stepMinutes: number): Date[] {
    const ticks: Date[] = [];

    for (let time = Math.ceil(from / SCAN_STEP) * SCAN_STEP; time < to; time += SCAN_STEP) {
        const moment = new Date(time);

        if ((moment.getHours() * 60 + moment.getMinutes()) % stepMinutes === 0) {
            ticks.push(moment);
        }
    }

    return ticks;
}

/** Ticks follow the clock on the wall, so they stay on full hours and midnights across a clock change. */
export function timeTicks(from: number, to: number, wanted: number): Date[] {
    const step = TICK_STEPS.find((candidate) => (to - from) / candidate <= wanted) ?? 10 * DAY;
    const lastUseful = to - (to - from) * 0.05;

    return step >= DAY ? dayTicks(from, lastUseful, step / DAY) : clockTicks(from, lastUseful, step / MINUTE);
}

export const HOURS_ON_STRIP = 24;
const HOUR_MS = 3_600_000;
const QUARTERS_ON_STRIP = HOURS_ON_STRIP * 4;

export interface NightBand {
    from: number;
    to: number;
}

export interface HourTick {
    position: number;
    startsAt: Date;
    isMidnight: boolean;
}

export function stripStart(now: Date): Date {
    return new Date((Math.floor(now.getTime() / HOUR_MS) - (HOURS_ON_STRIP - 1)) * HOUR_MS);
}

export function slotStart(start: Date, index: number): Date {
    return new Date(start.getTime() + index * HOUR_MS);
}

export function positionOf(start: Date, moment: string | Date): number | null {
    const share = (new Date(moment).getTime() - start.getTime()) / (HOURS_ON_STRIP * HOUR_MS);

    return share < 0 || share > 1 ? null : share;
}

function quarterStart(start: Date, index: number): Date {
    return new Date(start.getTime() + (index * HOUR_MS) / 4);
}

function isNight(date: Date): boolean {
    const hour = date.getHours();

    return hour >= 22 || hour < 6;
}

export function nightBands(start: Date): NightBand[] {
    const bands: NightBand[] = [];

    for (let index = 0; index < QUARTERS_ON_STRIP; index++) {
        if (!isNight(quarterStart(start, index))) {
            continue;
        }

        const previous = bands.at(-1);

        if (previous !== undefined && previous.to === index) {
            previous.to = index + 1;
        } else {
            bands.push({ from: index, to: index + 1 });
        }
    }

    return bands.map((band) => ({ from: band.from / QUARTERS_ON_STRIP, to: band.to / QUARTERS_ON_STRIP }));
}

export function hourTicks(start: Date, everyHours: number): HourTick[] {
    const ticks: HourTick[] = [];

    for (let index = 0; index < QUARTERS_ON_STRIP; index++) {
        const startsAt = quarterStart(start, index);
        const hour = startsAt.getHours();
        const isRepeated = ticks.at(-1)?.startsAt.getHours() === hour;

        if (startsAt.getMinutes() === 0 && hour % everyHours === 0 && !isRepeated) {
            ticks.push({ position: index / QUARTERS_ON_STRIP, startsAt, isMidnight: hour === 0 });
        }
    }

    return ticks;
}

export function stepPath(values: number[], maximum: number, width: number, baseline: number, height: number): string {
    if (values.length === 0) {
        return '';
    }

    const slot = width / values.length;
    const ceiling = Math.max(maximum, 1);
    const commands = values.map((value, index) => {
        const y = round(baseline - (value / ceiling) * height);
        const start = index === 0 ? `M0 ${y}` : `V${y}`;

        return `${start}H${round((index + 1) * slot)}`;
    });

    return commands.join('');
}

export function closeToBaseline(path: string, baseline: number): string {
    return path === '' ? '' : `${path}V${baseline}H0Z`;
}

export function thinOut(values: number[], most: number): number[] {
    const size = Math.ceil(values.length / most);

    if (size <= 1) {
        return values;
    }

    return Array.from({ length: Math.ceil(values.length / size) }, (_, index) =>
        Math.max(...values.slice(index * size, (index + 1) * size)),
    );
}

export function round(value: number): number {
    return Math.round(value * 100) / 100;
}

export function niceMaximum(value: number): number {
    if (value <= 0) {
        return 1;
    }

    const magnitude = 10 ** Math.floor(Math.log10(value));
    const steps = [1, 2, 3, 4, 6, 8, 10];
    const step = steps.find((candidate) => candidate * magnitude >= value) ?? 10;

    return step * magnitude;
}

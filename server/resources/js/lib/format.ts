import type { Locale } from '@/api/types';

const LOCALE_TAGS: Record<Locale, string> = { en: 'en-GB', sk: 'sk-SK' };
const NO_BREAK_SPACE = '\u00a0';
const SECOND = 1000;
const MINUTE = 60 * SECOND;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

/** The same clock time comes twice or never within an hour of a clock change, so the zone has to be named. */
function isNearClockChange(date: Date): boolean {
    const offsetAt = (time: number): number => new Date(time).getTimezoneOffset();

    return offsetAt(date.getTime() - HOUR) !== offsetAt(date.getTime() + HOUR);
}

export function createFormat(locale: Locale) {
    const tag = LOCALE_TAGS[locale];
    const whole = new Intl.NumberFormat(tag, { maximumFractionDigits: 0, useGrouping: true });
    const compact = new Intl.NumberFormat(tag, { notation: 'compact', maximumFractionDigits: 1 });
    const oneDecimal = new Intl.NumberFormat(tag, { maximumFractionDigits: 1 });
    const percentage = new Intl.NumberFormat(tag, { style: 'percent', maximumFractionDigits: 1 });
    const relative = new Intl.RelativeTimeFormat(tag, { numeric: 'always', style: 'short' });
    const present = new Intl.RelativeTimeFormat(tag, { numeric: 'auto' });
    const clock = new Intl.DateTimeFormat(tag, { hour: '2-digit', minute: '2-digit' });
    const zonedClock = new Intl.DateTimeFormat(tag, { hour: '2-digit', minute: '2-digit', timeZoneName: 'short' });
    const clockWithSeconds = new Intl.DateTimeFormat(tag, { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    const day = new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short' });
    const dayWithWeekday = new Intl.DateTimeFormat(tag, { weekday: 'short', day: 'numeric', month: 'short' });
    const moment = new Intl.DateTimeFormat(tag, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
    const zonedMoment = new Intl.DateTimeFormat(tag, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        timeZoneName: 'short',
    });
    const complete = new Intl.DateTimeFormat(tag, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        timeZoneName: 'short',
    });

    function unambiguous(value: string | Date, plain: Intl.DateTimeFormat, zoned: Intl.DateTimeFormat): string {
        const date = new Date(value);

        return (isNearClockChange(date) ? zoned : plain).format(date);
    }

    function unit(value: number, name: string): string {
        return `${value < 10 ? oneDecimal.format(value) : whole.format(value)}${NO_BREAK_SPACE}${name}`;
    }

    function duration(milliseconds: number | null): string {
        if (milliseconds === null) {
            return '';
        }

        if (milliseconds < SECOND) {
            return unit(milliseconds, 'ms');
        }

        if (milliseconds < MINUTE) {
            return unit(milliseconds / SECOND, 's');
        }

        if (milliseconds < HOUR) {
            return unit(milliseconds / MINUTE, 'min');
        }

        if (milliseconds < 2 * DAY) {
            return unit(milliseconds / HOUR, 'h');
        }

        return unit(milliseconds / DAY, 'd');
    }

    function ago(value: string | Date, now: Date): string {
        return distanceOf(value, now).replaceAll(' ', NO_BREAK_SPACE);
    }

    function distanceOf(value: string | Date, now: Date): string {
        const difference = new Date(value).getTime() - now.getTime();
        const distance = Math.abs(difference);

        if (distance < 5 * SECOND) {
            return present.format(0, 'second');
        }

        if (distance < MINUTE) {
            return relative.format(Math.round(difference / SECOND), 'second');
        }

        if (distance < HOUR) {
            return relative.format(Math.round(difference / MINUTE), 'minute');
        }

        if (distance < DAY) {
            return relative.format(Math.round(difference / HOUR), 'hour');
        }

        return relative.format(Math.round(difference / DAY), 'day');
    }

    return {
        number: (value: number) => whole.format(value),
        compact: (value: number) => (Math.abs(value) < 10_000 ? whole.format(value) : compact.format(value)),
        decimal: (value: number) => (Math.abs(value) < 10 ? oneDecimal.format(value) : whole.format(value)),
        percent: (value: number) => percentage.format(value / 100),
        duration,
        ago,
        clock: (value: string | Date) => unambiguous(value, clock, zonedClock),
        clockWithSeconds: (value: string | Date) => clockWithSeconds.format(new Date(value)),
        day: (value: string | Date) => day.format(new Date(value)),
        weekday: (value: string | Date) => dayWithWeekday.format(new Date(value)),
        moment: (value: string | Date) => unambiguous(value, moment, zonedMoment),
        complete: (value: string | Date) => complete.format(new Date(value)),
    };
}

export type Format = ReturnType<typeof createFormat>;

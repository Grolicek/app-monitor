export function browserTimeZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

export function timeZones(current: string): { value: string; label: string }[] {
    const supported = Intl.supportedValuesOf('timeZone');
    const zones = current === '' || supported.includes(current) ? supported : [current, ...supported];

    return zones.map((zone) => ({ value: zone, label: zone.replaceAll('_', ' ') }));
}

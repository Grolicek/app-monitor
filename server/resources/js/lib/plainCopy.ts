export function plainCopy<T>(value: T): T {
    if (Array.isArray(value)) {
        return value.map(plainCopy) as T;
    }

    if (value !== null && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, entry]) => [key, plainCopy(entry)])) as T;
    }

    return value;
}

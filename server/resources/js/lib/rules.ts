export const PASSWORD_MINIMUM = 10;

export function missing(value: string, message: string): string | null {
    return value.trim() === '' ? message : null;
}

export function emailProblem(value: string, whenMissing: string, whenWrong: string): string | null {
    if (value.trim() === '') {
        return whenMissing;
    }

    return /^[^\s@]+@[^\s@]+$/.test(value.trim()) ? null : whenWrong;
}

export function passwordProblem(value: string, whenMissing: string, whenShort: string): string | null {
    if (value === '') {
        return whenMissing;
    }

    return value.length < PASSWORD_MINIMUM ? whenShort : null;
}

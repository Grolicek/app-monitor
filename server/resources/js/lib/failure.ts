import { ApiError } from '@/api/client';

const REFUSED = 422;

/** The server explains a refusal in words, so they are shown. Every other failure gets the general text. */
export function failureText(error: unknown, general: string): string {
    if (!(error instanceof ApiError) || error.status !== REFUSED) {
        return general;
    }

    return Object.values(error.fields)[0]?.[0] ?? (error.message === '' ? general : error.message);
}

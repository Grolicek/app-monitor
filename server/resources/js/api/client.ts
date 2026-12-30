export type FieldErrors = Record<string, string[]>;
export type Query = Record<string, string | number | null | undefined>;
export type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
export type Transport = (url: string, init: RequestInit) => Promise<Response>;

export class ApiError extends Error {
    constructor(
        readonly status: number,
        message: string,
        readonly fields: FieldErrors = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }

    get isUnreachable(): boolean {
        return this.status === 0 || this.status >= 500;
    }
}

interface Listeners {
    answered: () => void;
    unreachable: () => void;
    signedOut: () => void;
}

const SESSION_EXPIRED = 419;
const REQUEST_TIMEOUT_MS = 20_000;

let transport: Transport = (url, init) => fetch(url, init);
let listeners: Listeners = { answered: () => undefined, unreachable: () => undefined, signedOut: () => undefined };

export function useTransport(replacement: Transport): void {
    transport = replacement;
}

export function listenToClient(callbacks: Listeners): void {
    listeners = callbacks;
}

function readCookie(name: string): string | null {
    const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${name}=`));

    return entry === undefined ? null : decodeURIComponent(entry.slice(name.length + 1));
}

export function withQuery(path: string, query: Query = {}): string {
    const parameters = new URLSearchParams();

    for (const [key, value] of Object.entries(query)) {
        if (value !== null && value !== undefined && value !== '') {
            parameters.set(key, String(value));
        }
    }

    const text = parameters.toString();

    return text === '' ? path : `${path}?${text}`;
}

async function send(method: Method, url: string, body: unknown, signal?: AbortSignal): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Accept-Language': document.documentElement.lang || 'en',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const token = readCookie('XSRF-TOKEN');

    if (token !== null) {
        headers['X-XSRF-TOKEN'] = token;
    }

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const timeout = AbortSignal.timeout(REQUEST_TIMEOUT_MS);

    return transport(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
        signal: signal === undefined ? timeout : AbortSignal.any([signal, timeout]),
    });
}

async function readBody(response: Response): Promise<unknown> {
    if (response.status === 204) {
        return undefined;
    }

    const text = await response.text();

    if (text === '') {
        return undefined;
    }

    try {
        return JSON.parse(text);
    } catch {
        return undefined;
    }
}

function toError(status: number, body: unknown): ApiError {
    const answer = (body ?? {}) as { message?: string; errors?: FieldErrors };

    return new ApiError(status, answer.message ?? '', answer.errors ?? {});
}

export async function request<T>(method: Method, url: string, body?: unknown, signal?: AbortSignal): Promise<T> {
    let response: Response;

    try {
        response = await send(method, url, body, signal);

        if (response.status === SESSION_EXPIRED) {
            await send('GET', '/api/v1/session', undefined, signal);
            response = await send(method, url, body, signal);
        }
    } catch (error) {
        if (signal?.aborted === true) {
            throw error;
        }

        listeners.unreachable();
        throw new ApiError(0, '');
    }

    if (response.status >= 500) {
        listeners.unreachable();
    } else {
        listeners.answered();
    }

    const answer = await readBody(response);

    if (!response.ok) {
        if (response.status === 401) {
            listeners.signedOut();
        }

        throw toError(response.status, answer);
    }

    return answer as T;
}

export async function requestData<T>(method: Method, url: string, body?: unknown, signal?: AbortSignal): Promise<T> {
    const answer = await request<{ data: T } | undefined>(method, url, body, signal);

    return answer?.data as T;
}

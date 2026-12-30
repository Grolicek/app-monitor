import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, listenToClient, request, useTransport, withQuery } from '@/api/client';

const json = (body: unknown, status = 200): Response => new Response(JSON.stringify(body), { status });

afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

describe('request', () => {
    it('sends the token of the cookie', async () => {
        document.cookie = 'XSRF-TOKEN=a%3Db';
        const transport = vi.fn(() => Promise.resolve(json({ data: 1 })));
        useTransport(transport);
        await request('POST', '/x', { a: 1 });

        expect(transport.mock.lastCall).toMatchObject([
            '/x',
            { method: 'POST', body: '{"a":1}', headers: { 'X-XSRF-TOKEN': 'a=b' } },
        ]);
    });

    it('renews an expired token once and repeats the request', async () => {
        const answers = [json({}, 419), json({}), json({ done: true })];
        const transport = vi.fn(() => Promise.resolve(answers.shift() ?? json({}, 500)));
        useTransport(transport);

        await expect(request('POST', '/x')).resolves.toEqual({ done: true });
        expect(transport).toHaveBeenCalledTimes(3);
    });

    it('reports validation, sign out and an unreachable server', async () => {
        const answered = vi.fn();
        const unreachable = vi.fn();
        const signedOut = vi.fn();
        listenToClient({ answered, unreachable, signedOut });

        useTransport(() => Promise.resolve(json({ message: 'No', errors: { name: ['Short'] } }, 422)));
        await expect(request('POST', '/x')).rejects.toMatchObject({ status: 422, fields: { name: ['Short'] } });

        useTransport(() => Promise.resolve(json({}, 401)));
        await expect(request('GET', '/x')).rejects.toBeInstanceOf(ApiError);
        expect(signedOut).toHaveBeenCalledOnce();

        useTransport(() => Promise.reject(new TypeError('network')));
        await expect(request('GET', '/x')).rejects.toMatchObject({ status: 0, isUnreachable: true });
        expect(unreachable).toHaveBeenCalledOnce();
    });
});

describe('withQuery', () => {
    it('leaves empty values out', () => {
        expect(withQuery('/x', { a: 'b c', b: '', c: null, d: 0 })).toBe('/x?a=b+c&d=0');
    });
});

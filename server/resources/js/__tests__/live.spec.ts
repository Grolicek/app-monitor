import { QueryClient, useQuery, VueQueryPlugin } from '@tanstack/vue-query';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { useTransport } from '@/api/client';
import { startLive, useLive, useStreamSource } from '@/composables/useLive';
import { loadSession } from '@/composables/useSession';
import { isSafeToRefresh, keysOf, parseSignal } from '@/lib/live';
import type { StreamSource } from '@/lib/liveStream';
import { createRefresher } from '@/lib/refresher';
import { ELECTION_MS, SILENCE_MS } from '@/lib/tabShare';

const json = (body: unknown, status = 200): Response => new Response(JSON.stringify(body), { status });
const session = {
    product: { name: 'Monitor', slug: 'monitor' },
    user: { id: 1, locale: 'en' },
    workspaces: [{ id: 7, slug: 'acme', name: 'Acme', role: 'owner' }],
    oidc: { enabled: false, label: null, passwordUrl: null },
    mailEnabled: true,
    setupRequired: false,
};

class FakeSource implements StreamSource {
    static opened: FakeSource[] = [];
    onopen: StreamSource['onopen'] = null;
    onmessage: StreamSource['onmessage'] = null;
    onerror: StreamSource['onerror'] = null;
    isClosed = false;

    constructor() {
        FakeSource.opened.push(this);
    }

    close(): void {
        this.isClosed = true;
    }

    signal(parts: string[], environment: number | null = 3): void {
        this.onmessage?.(new MessageEvent('message', { data: JSON.stringify({ workspace: 7, environment, parts }) }));
    }
}

const latest = (): FakeSource => FakeSource.opened.at(-1) as FakeSource;
const openStreams = (): number => FakeSource.opened.filter((source) => !source.isClosed).length;

function setVisibility(state: DocumentVisibilityState): void {
    vi.spyOn(document, 'visibilityState', 'get').mockReturnValue(state);
    document.dispatchEvent(new Event('visibilitychange'));
}

function installTabs(): void {
    const channels = new Set<{ onmessage: ((event: { data: unknown }) => void) | null }>();

    vi.stubGlobal(
        'BroadcastChannel',
        class {
            onmessage = null;
            constructor() {
                channels.add(this);
            }
            postMessage(data: unknown): void {
                const others = [...channels].filter((channel) => channel !== this);
                queueMicrotask(() => others.forEach((channel) => channel.onmessage?.({ data })));
            }
            close(): void {
                channels.delete(this);
            }
        },
    );
}

async function openStream(): Promise<void> {
    await vi.advanceTimersByTimeAsync(ELECTION_MS);
    latest().onopen?.(new Event('open'));
}

function openTab(load = vi.fn(() => Promise.resolve(1)), key: unknown[] = ['acme', 'overview']) {
    const queryClient = new QueryClient();
    const isActive = ref(true);
    const wrapper = mount(
        defineComponent({
            setup() {
                startLive();
                useQuery({ queryKey: key, queryFn: load, enabled: isActive });

                return () => h('div');
            },
        }),
        { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
    );

    return { load, wrapper };
}

let ticket: () => Response;
let tickets = 0;

beforeEach(async () => {
    installTabs();
    FakeSource.opened = [];
    tickets = 0;
    ticket = () => json({ data: { url: '/hub', renewAfterSeconds: 120 } });
    useTransport((url) => {
        if (url === '/api/v1/live') {
            tickets++;

            return Promise.resolve(ticket());
        }

        return Promise.resolve(json({ data: session }));
    });
    useStreamSource(() => new FakeSource());
    await loadSession();
    vi.useFakeTimers();
    vi.spyOn(Math, 'random').mockReturnValue(1);
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('signals', () => {
    it('ignores what is not a signal and parts that it does not know', () => {
        expect(parseSignal('{')).toBeNull();
        expect(parseSignal('null')).toBeNull();
        expect(parseSignal('{"workspace":"7","parts":[]}')).toBeNull();
        expect(parseSignal('{"workspace":7,"environment":3,"parts":["queues","toString"]}')).toEqual({
            workspace: 7,
            environment: 3,
            parts: ['queues'],
        });
    });

    it('maps a part to the lists that show it, only of its own environment', () => {
        expect(keysOf({ workspace: 7, environment: 3, parts: ['queues'] })).toEqual([
            ['environment', 3],
            ['queues', 3],
        ]);
        expect(keysOf({ workspace: 7, environment: null, parts: ['settings'] })).toContainEqual(['projects']);
        expect(isSafeToRefresh(['acme', 'settings'])).toBe(false);
    });
});

describe('refresher', () => {
    it('runs at once, then at most once in a second, and once more after the last request', async () => {
        const run = vi.fn(() => Promise.resolve());
        const refresher = createRefresher(run);

        for (let step = 0; step < 50; step++) {
            refresher.request('a');
            await vi.advanceTimersByTimeAsync(100);
        }

        const during = run.mock.calls.length;
        await vi.advanceTimersByTimeAsync(10_000);

        expect(during).toBeGreaterThanOrEqual(4);
        expect(during).toBeLessThanOrEqual(6);
        expect(run.mock.calls.length - during).toBeLessThanOrEqual(2);
        expect(run.mock.calls.length).toBeGreaterThan(during);
    });

    it('covers a change that the server held back after the signal', async () => {
        let stored = 1;
        let seen = 0;
        const refresher = createRefresher(() => {
            seen = stored;

            return Promise.resolve();
        });
        refresher.request('a');
        await vi.advanceTimersByTimeAsync(900);
        stored = 2;
        await vi.advanceTimersByTimeAsync(400);

        expect(seen).toBe(2);
    });
});

describe('useLive', () => {
    it('reads the shown data again within moments of a signal and polls slowly meanwhile', async () => {
        const { load, wrapper } = openTab();
        const { state, lastSignalAt, pollingInterval } = useLive();
        const interval = pollingInterval(30_000);
        await flushPromises();
        expect([state.value, interval.value]).toEqual(['connecting', 30_000]);

        await openStream();
        await vi.advanceTimersByTimeAsync(20_000);
        expect([state.value, interval.value, lastSignalAt.value]).toEqual(['live', 120_000, null]);

        const before = load.mock.calls.length;
        latest().signal(['queues']);
        await vi.advanceTimersByTimeAsync(3_000);
        expect(load.mock.calls.length).toBe(before);

        latest().signal(['traffic']);
        await vi.advanceTimersByTimeAsync(50);
        expect(load.mock.calls.length).toBe(before + 1);
        expect(lastSignalAt.value).toBeInstanceOf(Date);

        wrapper.unmount();
        expect([state.value, openStreams()]).toEqual(['polling', 0]);
    });

    it('opens the renewed stream before it closes the present one', async () => {
        const { wrapper } = openTab();
        await openStream();
        const first = latest();
        await vi.advanceTimersByTimeAsync(120_000);
        expect([FakeSource.opened.length, first.isClosed]).toEqual([2, false]);

        latest().onopen?.(new Event('open'));
        expect([first.isClosed, openStreams(), useLive().state.value]).toEqual([true, 1, 'live']);
        wrapper.unmount();
    });

    it('returns to polling when the connection stays lost, tries less and less, and reads everything afterwards', async () => {
        const { load, wrapper } = openTab();
        await openStream();
        await vi.advanceTimersByTimeAsync(20_000);
        latest().onerror?.(new Event('error'));
        expect(useLive().state.value).toBe('connecting');

        ticket = () => json({}, 503);
        const known = tickets;
        await vi.advanceTimersByTimeAsync(3_600_000);
        expect(useLive().state.value).toBe('polling');
        expect(tickets - known).toBeLessThan(25);

        ticket = () => json({ data: { url: '/hub', renewAfterSeconds: 120 } });
        const opened = FakeSource.opened.length;

        for (let second = 0; second < 300 && FakeSource.opened.length === opened; second++) {
            await vi.advanceTimersByTimeAsync(1_000);
        }

        const before = load.mock.calls.length;
        latest().onopen?.(new Event('open'));
        await vi.advanceTimersByTimeAsync(50);
        expect(load.mock.calls.length).toBe(before + 1);
        wrapper.unmount();
    });

    it('stays with polling and asks no more when the server has no hub', async () => {
        ticket = () => json({ data: null });
        const { wrapper } = openTab();
        await vi.advanceTimersByTimeAsync(3_600_000);

        expect([useLive().state.value, tickets, FakeSource.opened.length]).toEqual(['polling', 1, 0]);
        wrapper.unmount();
    });

    it('closes a hidden page and reads everything again when it returns', async () => {
        const { load, wrapper } = openTab();
        await openStream();
        setVisibility('hidden');
        await vi.advanceTimersByTimeAsync(299_000);
        expect(openStreams()).toBe(1);
        await vi.advanceTimersByTimeAsync(2_000);
        expect(openStreams()).toBe(0);

        const before = load.mock.calls.length;
        setVisibility('visible');
        await vi.advanceTimersByTimeAsync(ELECTION_MS);
        expect(openStreams()).toBe(1);
        expect(load.mock.calls.length).toBeGreaterThan(before);
        wrapper.unmount();
    });

    it('leaves a form alone while everything is read again', async () => {
        const { load, wrapper } = openTab(undefined, ['acme', 'settings']);
        await flushPromises();
        const before = load.mock.calls.length;
        await openStream();
        latest().signal(['settings'], null);
        await vi.advanceTimersByTimeAsync(30_000);

        expect(load.mock.calls.length).toBe(before);
        wrapper.unmount();
    });

    it('shares one stream between the tabs and hands it over', async () => {
        const first = openTab();
        const second = openTab();
        await openStream();
        expect(FakeSource.opened).toHaveLength(1);

        await vi.advanceTimersByTimeAsync(20_000);
        const before = second.load.mock.calls.length;
        latest().signal(['traffic']);
        await vi.advanceTimersByTimeAsync(50);
        expect(second.load.mock.calls.length).toBe(before + 1);

        first.wrapper.unmount();
        await vi.advanceTimersByTimeAsync(ELECTION_MS);
        expect([FakeSource.opened.length, openStreams()]).toEqual([2, 1]);
        second.wrapper.unmount();
        expect(openStreams()).toBe(0);
    });

    it('follows a tab that leads, answers a newcomer, and takes over when the leader falls silent', async () => {
        const other = new BroadcastChannel('monitor-live');
        const heard: { type: string }[] = [];
        other.onmessage = (event) => heard.push(event.data);
        const { wrapper } = openTab();
        other.postMessage({ type: 'lead', id: 0 });
        other.postMessage({ type: 'state', state: 'live' });
        await vi.advanceTimersByTimeAsync(SILENCE_MS - 1_000);
        expect([useLive().state.value, FakeSource.opened.length]).toEqual(['live', 0]);

        await vi.advanceTimersByTimeAsync(1_000);
        latest().onopen?.(new Event('open'));
        expect(openStreams()).toBe(1);

        heard.length = 0;
        other.postMessage({ type: 'hello' });
        await vi.advanceTimersByTimeAsync(50);
        expect(heard).toContainEqual({ type: 'state', state: 'live' });

        other.postMessage({ type: 'lead', id: -1 });
        await vi.advanceTimersByTimeAsync(50);
        expect(openStreams()).toBe(0);
        wrapper.unmount();
    });
});

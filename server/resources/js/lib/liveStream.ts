export type LiveState = 'live' | 'connecting' | 'polling';

export interface LiveTicket {
    url: string;
    renewAfterSeconds: number;
}

export interface StreamSource {
    onopen: ((event: Event) => unknown) | null;
    onmessage: ((event: MessageEvent) => unknown) | null;
    onerror: ((event: Event) => unknown) | null;
    close: () => void;
}

interface StreamOptions {
    requestTicket: () => Promise<LiveTicket | null>;
    open: (url: string) => StreamSource;
    onState: (state: LiveState) => void;
    onSignal: (text: string) => void;
    onOpenedAfterGap: () => void;
}

export const OPEN_TIMEOUT_MS = 10_000;

const FIRST_PAUSE_MS = 2_000;
const LONGEST_PAUSE_MS = 300_000;
const FAILURES_UNTIL_POLLING = 3;

/**
 * Keeps one stream open. A renewed stream opens before the present one closes, so nothing is missed in between.
 */
export function createLiveStream(options: StreamOptions) {
    let current: StreamSource | null = null;
    let candidate: StreamSource | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let failures = 0;
    let run = 0;

    function schedule(action: () => void, delay: number): void {
        clearTimeout(timer);
        timer = setTimeout(action, delay);
    }

    function close(source: StreamSource | null): void {
        if (source !== null) {
            source.onopen = null;
            source.onmessage = null;
            source.onerror = null;
            source.close();
        }
    }

    function fail(): void {
        close(candidate);
        candidate = null;
        failures++;

        if (current === null) {
            options.onState(failures < FAILURES_UNTIL_POLLING ? 'connecting' : 'polling');
        }

        const pause = Math.min(LONGEST_PAUSE_MS, FIRST_PAUSE_MS * 2 ** (failures - 1));
        schedule(() => void connect(), pause * (0.5 + Math.random() / 2));
    }

    function follow(source: StreamSource, renewAfterSeconds: number): void {
        const isAfterGap = current === null;
        close(current);
        current = source;
        candidate = null;
        failures = 0;
        source.onerror = () => {
            close(source);
            current = null;
            fail();
        };
        schedule(() => void connect(), renewAfterSeconds * 1_000);

        if (isAfterGap) {
            options.onState('live');
            options.onOpenedAfterGap();
        }
    }

    async function connect(): Promise<void> {
        const ownRun = ++run;
        let ticket: LiveTicket | null;

        try {
            ticket = await options.requestTicket();
        } catch {
            if (ownRun === run) {
                fail();
            }

            return;
        }

        if (ownRun !== run) {
            return;
        }

        if (ticket === null) {
            stop();
            options.onState('polling');

            return;
        }

        const { url, renewAfterSeconds } = ticket;
        const source = options.open(url);
        close(candidate);
        candidate = source;
        source.onmessage = (event) => options.onSignal(String(event.data));
        source.onopen = () => follow(source, renewAfterSeconds);
        source.onerror = fail;
        schedule(fail, OPEN_TIMEOUT_MS);
    }

    function start(): void {
        options.onState('connecting');
        void connect();
    }

    function stop(): void {
        run++;
        clearTimeout(timer);
        close(candidate);
        close(current);
        candidate = null;
        current = null;
        failures = 0;
    }

    return { start, stop };
}

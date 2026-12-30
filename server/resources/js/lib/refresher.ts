export const SHORTEST_GAP_MS = 1_000;
export const FOLLOW_UP_MS = 1_200;

const GAP_PER_DURATION = 5;

interface Entry {
    timer: ReturnType<typeof setTimeout> | undefined;
    isRunning: boolean;
    mayStartAt: number;
    followUpAt: number;
}

/**
 * Repeats a request for the same key at most once in a second, less often when it is slow. One run always starts
 * after the last request has settled, because the server holds back signals that follow each other too closely.
 */
export function createRefresher(run: (key: string) => Promise<unknown>) {
    const entries = new Map<string, Entry>();

    function arm(key: string, entry: Entry, at: number): void {
        entry.timer = setTimeout(() => void start(key, entry), Math.max(0, at - Date.now()));
    }

    async function start(key: string, entry: Entry): Promise<void> {
        const startedAt = Date.now();
        entry.timer = undefined;
        entry.isRunning = true;

        try {
            await run(key);
        } finally {
            const duration = Date.now() - startedAt;
            entry.isRunning = false;
            entry.mayStartAt = startedAt + Math.max(SHORTEST_GAP_MS, duration * GAP_PER_DURATION);

            if (entry.followUpAt > startedAt && entries.get(key) === entry) {
                arm(key, entry, Math.max(entry.followUpAt, entry.mayStartAt));
            }
        }
    }

    function request(key: string): void {
        const entry = entries.get(key) ?? { timer: undefined, isRunning: false, mayStartAt: 0, followUpAt: 0 };
        const isQuiet = entry.timer === undefined && !entry.isRunning;
        entries.set(key, entry);
        entry.followUpAt = Date.now() + FOLLOW_UP_MS;

        if (isQuiet) {
            arm(key, entry, entry.mayStartAt);
        }
    }

    function stop(): void {
        entries.forEach((entry) => clearTimeout(entry.timer));
        entries.clear();
    }

    return { request, stop };
}

import { useQueryClient, type QueryClient } from '@tanstack/vue-query';
import { computed, onScopeDispose, readonly, ref, type ComputedRef, type DeepReadonly, type Ref } from 'vue';
import { requestData } from '@/api/client';
import { isSafeToRefresh, keysOf, parseSignal } from '@/lib/live';
import { createLiveStream, type LiveState, type LiveTicket, type StreamSource } from '@/lib/liveStream';
import { createRefresher } from '@/lib/refresher';
import { shareTabs, type TabNews, type TabShare } from '@/lib/tabShare';
import { currentSession } from './useSession';

export type { LiveState } from '@/lib/liveStream';

export const LIVE_POLL_MS = 120_000;
export const HIDDEN_LIMIT_MS = 5 * 60_000;
export const AFTER_GAP_MS = 12_000;

const EVERYTHING = 'everything';

const state = ref<LiveState>('polling');
const lastSignalAt = ref<Date | null>(null);
let openSource = (url: string): StreamSource => new EventSource(url);

export function useStreamSource(replacement: (url: string) => StreamSource): void {
    openSource = replacement;
}

export function pollingInterval(normal: number): ComputedRef<number> {
    return computed(() => (state.value === 'live' ? Math.max(normal, LIVE_POLL_MS) : normal));
}

export function useLive(): {
    state: DeepReadonly<Ref<LiveState>>;
    lastSignalAt: DeepReadonly<Ref<Date | null>>;
    pollingInterval: (normal: number) => ComputedRef<number>;
} {
    return { state: readonly(state), lastSignalAt: readonly(lastSignalAt), pollingInterval };
}

function refresh(queryClient: QueryClient, key: string): Promise<void> {
    if (key === EVERYTHING) {
        return queryClient.invalidateQueries(
            { predicate: (query) => isSafeToRefresh(query.queryKey) },
            { cancelRefetch: false },
        );
    }

    const queryKey = JSON.parse(key) as unknown[];
    const isNeeded = document.visibilityState === 'visible' || queryKey[1] === 'overview';

    return queryClient.invalidateQueries(
        { queryKey, refetchType: isNeeded ? 'active' : 'none' },
        { cancelRefetch: false },
    );
}

/**
 * Follows the changes of the server for as long as the calling component lives. Call it once in the signed in area.
 */
export function startLive(): void {
    const queryClient = useQueryClient();
    const refresher = createRefresher((key) => refresh(queryClient, key));
    let share: TabShare | null = null;
    let isPaused = true;
    let hiddenTimer: ReturnType<typeof setTimeout> | undefined;
    let gapTimer: ReturnType<typeof setTimeout> | undefined;

    const stream = createLiveStream({
        requestTicket: () => requestData<LiveTicket | null>('POST', '/api/v1/live'),
        open: (url) => openSource(url),
        onState: (next) => announce({ type: 'state', state: next }),
        onSignal: (text) => announce({ type: 'signal', text }),
        onOpenedAfterGap: () => announce({ type: 'gap' }),
    });

    function announce(message: TabNews): void {
        share?.tell(message);
        apply(message);
    }

    function apply(message: TabNews): void {
        if (message.type === 'state') {
            state.value = message.state;
        } else if (message.type === 'signal') {
            applySignal(message.text);
        } else if (message.type === 'gap') {
            refreshAfterGap();
        }
    }

    function applySignal(text: string): void {
        const signal = parseSignal(text);
        const slug = currentSession()?.workspaces.find((entry) => entry.id === signal?.workspace)?.slug;

        if (signal !== null && slug !== undefined) {
            lastSignalAt.value = new Date();
            keysOf(signal).forEach((key) => refresher.request(JSON.stringify([slug, ...key])));
        }
    }

    /**
     * The second refresh covers the time in which the workers of the server still leave a restarted hub alone.
     */
    function refreshAfterGap(): void {
        refresher.request(EVERYTHING);
        clearTimeout(gapTimer);
        gapTimer = setTimeout(() => refresher.request(EVERYTHING), AFTER_GAP_MS);
    }

    function resume(): void {
        isPaused = false;
        state.value = 'connecting';
        share = shareTabs({
            lead: stream.start,
            follow: stream.stop,
            greet: () => share?.tell({ type: 'state', state: state.value }),
            hear: apply,
        });
    }

    function pause(): void {
        isPaused = true;
        stream.stop();
        share?.leave();
        share = null;
        state.value = 'polling';
    }

    function comeBack(): void {
        if (isPaused) {
            resume();
            refreshAfterGap();
        }
    }

    function followVisibility(): void {
        clearTimeout(hiddenTimer);

        if (document.visibilityState === 'hidden') {
            hiddenTimer = setTimeout(pause, HIDDEN_LIMIT_MS);
        } else {
            comeBack();
        }
    }

    document.addEventListener('visibilitychange', followVisibility);
    window.addEventListener('pagehide', pause);
    window.addEventListener('pageshow', comeBack);
    resume();

    onScopeDispose(() => {
        document.removeEventListener('visibilitychange', followVisibility);
        window.removeEventListener('pagehide', pause);
        window.removeEventListener('pageshow', comeBack);
        clearTimeout(hiddenTimer);
        clearTimeout(gapTimer);
        pause();
        refresher.stop();
    });
}

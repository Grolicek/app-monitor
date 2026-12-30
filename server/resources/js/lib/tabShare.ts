import type { LiveState } from './liveStream';

const NAME = 'monitor-live';

export const ELECTION_MS = 300;
export const PING_MS = 15_000;
export const SILENCE_MS = 40_000;

export type TabNews = { type: 'state'; state: LiveState } | { type: 'signal'; text: string } | { type: 'gap' };

type TabMessage = TabNews | { type: 'hello' } | { type: 'leave' } | { type: 'lead'; id: number };

interface TabRole {
    lead: () => void;
    follow: () => void;
    greet: () => void;
    hear: (news: TabNews) => void;
}

export interface TabShare {
    tell: (news: TabNews) => void;
    leave: () => void;
}

/**
 * Lets one tab of the browser lead. Another tab takes over when the leading one leaves or falls silent. Web Locks
 * would be shorter, but they are missing on plain HTTP, where a browser opens only six connections to a server.
 */
export function shareTabs(role: TabRole): TabShare {
    if (!('BroadcastChannel' in window)) {
        role.lead();

        return { tell: () => undefined, leave: () => undefined };
    }

    const id = Math.random();
    const channel = new BroadcastChannel(NAME);
    let isLeading = false;
    let election: ReturnType<typeof setTimeout> | undefined;
    let ping: ReturnType<typeof setInterval> | undefined;

    function send(message: TabMessage): void {
        channel.postMessage(message);
    }

    function claim(): void {
        isLeading = true;
        send({ type: 'lead', id });
        ping = setInterval(() => send({ type: 'lead', id }), PING_MS);
        role.lead();
    }

    function standAfter(delay: number): void {
        clearTimeout(election);
        election = setTimeout(claim, delay);
    }

    function meetLeader(otherId: number): void {
        if (!isLeading) {
            standAfter(SILENCE_MS);
        } else if (otherId < id) {
            isLeading = false;
            clearInterval(ping);
            role.follow();
            standAfter(SILENCE_MS);
            send({ type: 'hello' });
        } else {
            send({ type: 'lead', id });
        }
    }

    channel.onmessage = ({ data }: MessageEvent<TabMessage>) => {
        if (data.type === 'lead') {
            meetLeader(data.id);
        } else if (data.type === 'hello') {
            if (isLeading) {
                send({ type: 'lead', id });
                role.greet();
            }
        } else if (data.type === 'leave') {
            standAfter(Math.random() * ELECTION_MS);
        } else if (!isLeading) {
            role.hear(data);
        }
    };

    send({ type: 'hello' });
    standAfter(ELECTION_MS);

    return {
        tell: send,
        leave: () => {
            if (isLeading) {
                send({ type: 'leave' });
            }

            clearTimeout(election);
            clearInterval(ping);
            channel.close();
        },
    };
}

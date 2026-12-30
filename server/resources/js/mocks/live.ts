import type { LivePart } from '@/lib/live';
import type { StreamSource } from '@/lib/liveStream';
import * as fixtures from './fixtures';

const OPENS_AFTER_MS = 300;
const SIGNAL_EVERY_MS = 6_000;
const PARTS: LivePart[] = ['traffic', 'services', 'problems', 'queues'];

export function openMockStream(): StreamSource {
    const source: StreamSource = {
        onopen: null,
        onmessage: null,
        onerror: null,
        close: () => {
            clearTimeout(opening);
            clearInterval(speaking);
        },
    };
    let sent = 0;
    const opening = setTimeout(() => source.onopen?.(new Event('open')), OPENS_AFTER_MS);
    const speaking = setInterval(() => {
        const data = JSON.stringify({
            workspace: fixtures.session.workspaces[0]?.id,
            environment: 1,
            parts: [PARTS[sent++ % PARTS.length]],
        });
        source.onmessage?.(new MessageEvent('message', { data }));
    }, SIGNAL_EVERY_MS);

    return source;
}

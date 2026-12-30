import { useTransport } from '@/api/client';
import { useStreamSource } from '@/composables/useLive';
import { openMockStream } from './live';
import { answer, type MockScenario } from './server';

const LATENCY_MS = 60;

export function installMock(): void {
    const scenario = (new URLSearchParams(window.location.search).get('scenario') ??
        sessionStorage.getItem('scenario') ??
        'broken') as MockScenario;
    sessionStorage.setItem('scenario', scenario);

    useStreamSource(openMockStream);
    useTransport(async (url, init) => {
        await new Promise((resolve) => setTimeout(resolve, LATENCY_MS));

        return answer(scenario, new URL(url, window.location.origin), init);
    });
}

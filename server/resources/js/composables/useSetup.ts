import { useQueryClient } from '@tanstack/vue-query';
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { systemApi } from '@/api/endpoints';
import type { SetupReport, SetupStepState } from '@/api/types';
import { placeAfter, SETUP_STEPS } from '@/lib/setupSteps';
import { loadSession, useSession } from './useSession';
import { useServerQuery } from './useServerQuery';

const REPORT_KEY = ['@server', 'setup'];

export function useSetup() {
    const router = useRouter();
    const queryClient = useQueryClient();
    const { user } = useSession();
    const report = useServerQuery({
        key: ['setup'],
        load: (signal) => systemApi.setup(signal),
        enabled: () => user.value?.isAdministrator === true,
    });
    const steps = computed(() =>
        SETUP_STEPS.map((step) => {
            const known = report.data.value?.steps.find(({ key }) => key === step.key);

            return {
                ...step,
                state: known?.state ?? ('open' as SetupStepState),
                isRequired: known?.isRequired ?? true,
            };
        }),
    );
    const doneCount = computed(() => steps.value.filter(({ state }) => state === 'done').length);

    function accept(answer: SetupReport): void {
        queryClient.setQueryData(REPORT_KEY, answer);
    }

    async function goOn(key: string): Promise<void> {
        void queryClient.invalidateQueries({ queryKey: REPORT_KEY });
        await router.push(placeAfter(key));
    }

    async function skip(key: string): Promise<void> {
        accept(await systemApi.changeSetupStep(key, 'skipped'));
        await router.push(placeAfter(key));
    }

    async function finish(): Promise<void> {
        accept(await systemApi.finishSetup());
        await loadSession();
        await router.push({ name: 'home' });
    }

    return { report, steps, doneCount, goOn, skip, finish };
}

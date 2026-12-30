import { AppWindow, CircleArrowUp, LogIn, Mail, ShieldCheck, SlidersHorizontal } from '@lucide/vue';
import { defineAsyncComponent, type Component } from 'vue';

export interface SetupStepEntry {
    key: string;
    icon: Component;
    page: Component;
}

/** The one place that lists the steps. The rail, the phone menu, the pages and the overview read it. */
export const SETUP_STEPS: SetupStepEntry[] = [
    {
        key: 'administrator',
        icon: ShieldCheck,
        page: defineAsyncComponent(() => import('@/components/setup/AdministratorStep.vue')),
    },
    {
        key: 'general',
        icon: SlidersHorizontal,
        page: defineAsyncComponent(() => import('@/components/setup/GeneralStep.vue')),
    },
    { key: 'sign-in', icon: LogIn, page: defineAsyncComponent(() => import('@/components/setup/SignInStep.vue')) },
    { key: 'mail', icon: Mail, page: defineAsyncComponent(() => import('@/components/setup/MailStep.vue')) },
    {
        key: 'updates',
        icon: CircleArrowUp,
        page: defineAsyncComponent(() => import('@/components/setup/UpdatesStep.vue')),
    },
    {
        key: 'application',
        icon: AppWindow,
        page: defineAsyncComponent(() => import('@/components/setup/ApplicationStep.vue')),
    },
];

/** The place after a step, which is the overview at the end. */
export function placeAfter(key: string): { name: string; params?: { step: string } } {
    const next = SETUP_STEPS[SETUP_STEPS.findIndex((step) => step.key === key) + 1];

    return next === undefined ? { name: 'setup-overview' } : { name: 'setup-step', params: { step: next.key } };
}

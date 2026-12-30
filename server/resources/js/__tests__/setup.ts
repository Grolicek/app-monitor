import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import { mount, type VueWrapper } from '@vue/test-utils';
import type { Component } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n, setLocale } from '@/i18n';

const Blank = { template: '<div />' };
const NAMES = [
    'settings-channels',
    'problem',
    'problems',
    'environment',
    'event',
    'project',
    'settings-projects',
    'login',
    'home',
    'account',
    'overview',
    'users',
    'user-new',
];

export async function mountAt(
    component: Component,
    options: { path?: string; props?: Record<string, unknown> } = {},
): Promise<{ wrapper: VueWrapper; router: ReturnType<typeof createRouter> }> {
    await setLocale('en');
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/:workspace/here', name: 'here', component: Blank },
            { path: '/:workspace/invitation/:invitation', name: 'invitation', component: Blank },
            { path: '/:workspace/users/:member(\\d+)/:section?', name: 'user', component: Blank },
            ...NAMES.map((name) => ({ path: `/:workspace/${name}/:id?`, name, component: Blank })),
        ],
    });
    await router.push(options.path ?? '/acme/here');
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const wrapper = mount(component, {
        props: options.props,
        attachTo: document.body,
        global: { plugins: [i18n, router, [VueQueryPlugin, { queryClient }]] },
    });

    return { wrapper, router };
}

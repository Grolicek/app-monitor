import { createRouter, createWebHistory, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router';
import { currentSession, homeWorkspace, LAST_WORKSPACE_KEY, loadSession } from './composables/useSession';
import { store } from './lib/storage';

declare module 'vue-router' {
    interface RouteMeta {
        isGuest?: boolean;
        isOpen?: boolean;
        ownerOnly?: boolean;
    }
}

const SettingsLayout = () => import('./components/layout/SettingsLayout.vue');

async function guard(to: RouteLocationNormalized): Promise<RouteLocationRaw | boolean> {
    let session = currentSession();

    if (session === null) {
        try {
            session = await loadSession();
        } catch {
            return to.name === 'unreachable' ? true : { name: 'unreachable', query: { next: to.fullPath } };
        }
    }

    if (session.setupRequired) {
        return to.name === 'setup' ? true : { name: 'setup' };
    }

    if (to.meta.isOpen === true) {
        return true;
    }

    if (session.user === null) {
        return to.meta.isGuest === true ? true : { name: 'login', query: to.path === '/' ? {} : { next: to.fullPath } };
    }

    if (to.meta.isGuest === true || to.name === 'home') {
        const home = homeWorkspace();

        return home === null ? { name: 'account' } : { name: 'overview', params: { workspace: home } };
    }

    const workspace = to.params.workspace;

    if (typeof workspace === 'string') {
        if (!session.workspaces.some((entry) => entry.slug === workspace)) {
            return { name: 'missing', params: { path: to.path.split('/').filter(Boolean) } };
        }

        store(LAST_WORKSPACE_KEY, workspace);
    }

    return true;
}

export function createAppRouter() {
    const router = createRouter({
        history: createWebHistory('/'),
        scrollBehavior(to, from, saved) {
            if (saved !== null) {
                return saved;
            }

            const isSamePage = to.name === from.name && JSON.stringify(to.params) === JSON.stringify(from.params);

            return isSamePage ? false : { top: 0 };
        },
        routes: [
            { path: '/', name: 'home', component: () => import('./pages/MissingPage.vue') },
            {
                path: '/',
                component: () => import('./components/layout/GuestLayout.vue'),
                children: [
                    {
                        path: 'login',
                        name: 'login',
                        component: () => import('./pages/guest/LoginPage.vue'),
                        meta: { isGuest: true },
                    },
                    {
                        path: 'setup',
                        name: 'setup',
                        component: () => import('./pages/guest/SetupPage.vue'),
                        meta: { isGuest: true },
                    },
                    {
                        path: 'forgot-password',
                        name: 'forgot-password',
                        component: () => import('./pages/guest/ForgotPasswordPage.vue'),
                        meta: { isGuest: true },
                    },
                    {
                        path: 'reset-password/:token',
                        name: 'reset-password',
                        component: () => import('./pages/guest/ResetPasswordPage.vue'),
                        meta: { isOpen: true },
                    },
                    {
                        path: 'invitations/:invitation',
                        name: 'invitation',
                        component: () => import('./pages/guest/InvitationPage.vue'),
                        meta: { isOpen: true },
                    },
                    {
                        path: 'confirm-email',
                        name: 'confirm-email',
                        component: () => import('./pages/guest/ConfirmEmailPage.vue'),
                    },
                    {
                        path: 'unreachable',
                        name: 'unreachable',
                        component: () => import('./pages/guest/UnreachablePage.vue'),
                        meta: { isOpen: true },
                    },
                ],
            },
            {
                path: '/',
                component: () => import('./components/layout/AppLayout.vue'),
                children: [
                    { path: 'account', name: 'account', component: () => import('./pages/account/AccountPage.vue') },
                    { path: ':workspace', name: 'overview', component: () => import('./pages/OverviewPage.vue') },
                    {
                        path: ':workspace/problems',
                        name: 'problems',
                        component: () => import('./pages/ProblemsPage.vue'),
                    },
                    {
                        path: ':workspace/problems/:problem(\\d+)',
                        name: 'problem',
                        component: () => import('./pages/ProblemPage.vue'),
                    },
                    {
                        path: ':workspace/projects',
                        name: 'projects',
                        component: () => import('./pages/ProjectsPage.vue'),
                    },
                    {
                        path: ':workspace/projects/:project',
                        name: 'project',
                        component: () => import('./pages/ProjectPage.vue'),
                    },
                    {
                        path: ':workspace/environments/:environment(\\d+)',
                        component: () => import('./pages/environment/EnvironmentPage.vue'),
                        children: [
                            {
                                path: '',
                                name: 'environment',
                                component: () => import('./pages/environment/RequestsPane.vue'),
                            },
                            {
                                path: 'jobs',
                                name: 'environment-jobs',
                                component: () => import('./pages/environment/JobsPane.vue'),
                            },
                            {
                                path: 'queues',
                                name: 'environment-queues',
                                component: () => import('./pages/environment/QueuesPane.vue'),
                            },
                            {
                                path: 'schedule',
                                name: 'environment-schedule',
                                component: () => import('./pages/environment/SchedulePane.vue'),
                            },
                            {
                                path: 'services',
                                name: 'environment-services',
                                component: () => import('./pages/environment/ServicesPane.vue'),
                            },
                            {
                                path: 'events',
                                name: 'environment-events',
                                component: () => import('./pages/environment/EventsPane.vue'),
                            },
                        ],
                    },
                    {
                        path: ':workspace/events/:event(\\d+)',
                        name: 'event',
                        component: () => import('./pages/EventPage.vue'),
                    },
                    {
                        path: ':workspace/settings',
                        component: SettingsLayout,
                        children: [
                            {
                                path: '',
                                name: 'settings',
                                redirect: (to) => ({ name: 'settings-projects', params: to.params }),
                            },
                            {
                                path: 'projects',
                                name: 'settings-projects',
                                component: () => import('./pages/settings/ProjectsSettings.vue'),
                            },
                            {
                                path: 'projects/:project',
                                name: 'settings-project',
                                component: () => import('./pages/settings/ProjectSettings.vue'),
                            },
                            {
                                path: 'environments/:environment(\\d+)',
                                name: 'settings-environment',
                                component: () => import('./pages/settings/EnvironmentSettings.vue'),
                            },
                            {
                                path: 'channels',
                                name: 'settings-channels',
                                component: () => import('./pages/settings/ChannelsSettings.vue'),
                            },
                            {
                                path: 'exports',
                                name: 'settings-exports',
                                component: () => import('./pages/settings/ExportsSettings.vue'),
                            },
                            {
                                path: 'members',
                                name: 'settings-members',
                                component: () => import('./pages/settings/MembersSettings.vue'),
                            },
                            {
                                path: 'workspace',
                                name: 'settings-workspace',
                                component: () => import('./pages/settings/WorkspaceSettings.vue'),
                            },
                        ],
                    },
                    { path: ':path(.*)*', name: 'missing', component: () => import('./pages/MissingPage.vue') },
                ],
            },
        ],
    });

    router.beforeEach(guard);

    return router;
}

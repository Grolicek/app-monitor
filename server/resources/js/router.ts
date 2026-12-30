import { createRouter, createWebHistory, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router';
import { SETUP_STEPS } from './lib/setupSteps';
import { SYSTEM_SECTIONS } from './lib/systemSections';
import { currentSession, homeWorkspace, LAST_WORKSPACE_KEY, loadSession } from './composables/useSession';
import { trackNavigation } from './lib/pageLoading';
import { store } from './lib/storage';

declare module 'vue-router' {
    interface RouteMeta {
        isGuest?: boolean;
        isOpen?: boolean;
        ownerOnly?: boolean;
        administratorOnly?: boolean;
        /** The system section that the shared settings page shows. */
        section?: string;
    }
}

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

    if (session.user.mustEnableTwoFactor && to.name !== 'account-security') {
        return { name: 'account-security' };
    }

    if (to.meta.administratorOnly === true && !session.user.isAdministrator) {
        return { name: 'missing', params: { path: to.path.split('/').filter(Boolean) } };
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
                path: '/setup',
                component: () => import('./components/layout/SetupLayout.vue'),
                children: [
                    {
                        path: '',
                        name: 'setup',
                        component: () => import('./pages/guest/SetupPage.vue'),
                        meta: { isGuest: true },
                    },
                    {
                        path: 'overview',
                        name: 'setup-overview',
                        component: () => import('./pages/setup/OverviewPage.vue'),
                        meta: { administratorOnly: true },
                    },
                    {
                        path: `:step(${SETUP_STEPS.map((step) => step.key).join('|')})`,
                        name: 'setup-step',
                        component: () => import('./pages/setup/StepPage.vue'),
                        meta: { administratorOnly: true },
                    },
                ],
            },
            {
                path: '/',
                component: () => import('./components/layout/AppLayout.vue'),
                children: [
                    {
                        path: 'account',
                        name: 'account',
                        component: () => import('./pages/account/ProfilePage.vue'),
                    },
                    {
                        path: 'account/security',
                        name: 'account-security',
                        component: () => import('./pages/account/SecurityPage.vue'),
                    },
                    {
                        path: 'account/notifications',
                        name: 'account-notifications',
                        component: () => import('./pages/account/NotificationsPage.vue'),
                    },
                    {
                        path: 'account/appearance',
                        name: 'account-appearance',
                        component: () => import('./pages/account/AppearancePage.vue'),
                    },
                    {
                        path: 'account/language',
                        name: 'account-language',
                        component: () => import('./pages/account/LanguagePage.vue'),
                    },
                    {
                        path: 'system',
                        meta: { administratorOnly: true },
                        children: [
                            { path: '', name: 'system', redirect: { name: 'system-status' } },
                            {
                                path: 'status',
                                name: 'system-status',
                                component: () => import('./pages/system/StatusPage.vue'),
                            },
                            {
                                path: 'workspaces',
                                name: 'system-workspaces',
                                component: () => import('./pages/system/WorkspacesPage.vue'),
                            },
                            {
                                path: 'activity',
                                name: 'system-audit',
                                component: () => import('./pages/system/AuditPage.vue'),
                            },
                            {
                                path: 'updates',
                                name: 'system-updates',
                                component: () => import('./pages/system/UpdatesPage.vue'),
                            },
                            ...SYSTEM_SECTIONS.filter((section) => section !== 'updates').map((section) => ({
                                path: section,
                                name: `system-${section}`,
                                component: () => import('./pages/system/SectionPage.vue'),
                                meta: { section },
                            })),
                        ],
                    },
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
                        path: ':workspace/users',
                        name: 'users',
                        component: () => import('./pages/users/UsersPage.vue'),
                        meta: { ownerOnly: true },
                    },
                    {
                        path: ':workspace/users/new',
                        name: 'user-new',
                        component: () => import('./pages/users/NewUserPage.vue'),
                        meta: { ownerOnly: true },
                    },
                    {
                        path: ':workspace/users/:member(\\d+)/:section(access|notifications|security|activity)?',
                        name: 'user',
                        component: () => import('./pages/users/UserPage.vue'),
                        meta: { ownerOnly: true },
                    },
                    {
                        path: ':workspace/settings',
                        meta: { ownerOnly: true },
                        children: [
                            {
                                path: '',
                                name: 'settings',
                                redirect: (to) => ({ name: 'settings-workspace', params: to.params }),
                            },
                            {
                                path: 'projects',
                                name: 'settings-projects',
                                component: () => import('./pages/settings/ProjectsSettings.vue'),
                            },
                            {
                                path: 'projects/:project/:section(general|environments|issues)?',
                                name: 'settings-project',
                                component: () => import('./pages/settings/ProjectSettings.vue'),
                            },
                            {
                                path: 'environments/:environment(\\d+)/:section(general|services|checks|limits)?',
                                name: 'settings-environment',
                                component: () => import('./pages/settings/EnvironmentSettings.vue'),
                            },
                            {
                                path: 'environments/:environment(\\d+)/checks/:check(new|\\d+)',
                                name: 'settings-check',
                                component: () => import('./pages/settings/CheckSettings.vue'),
                            },
                            {
                                path: 'channels',
                                name: 'settings-channels',
                                component: () => import('./pages/settings/ChannelsSettings.vue'),
                            },
                            {
                                path: 'channels/:channel(new|\\d+)',
                                name: 'settings-channel',
                                component: () => import('./pages/settings/ChannelSettings.vue'),
                            },
                            {
                                path: 'exports',
                                name: 'settings-exports',
                                component: () => import('./pages/settings/ExportsSettings.vue'),
                            },
                            {
                                path: 'exports/:export(new|\\d+)',
                                name: 'settings-export',
                                component: () => import('./pages/settings/ExportSettings.vue'),
                            },
                            {
                                path: 'activity',
                                name: 'settings-audit',
                                component: () => import('./pages/settings/AuditSettings.vue'),
                            },
                            { path: 'members', redirect: (to) => ({ name: 'users', params: to.params }) },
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
    trackNavigation(router);

    return router;
}

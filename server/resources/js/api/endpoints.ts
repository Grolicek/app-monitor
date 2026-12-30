import { request, requestData, withQuery, type Query } from './client';
import { browserTimeZone } from '@/lib/zones';
import type {
    AccountChange,
    AccountSession,
    AccountSource,
    AuditEntry,
    Channel,
    Check,
    DirectoryPerson,
    EnvironmentDetail,
    EventDetail,
    EventSummary,
    Export,
    GroupSort,
    GroupSummary,
    Invitation,
    InvitedMember,
    IssueConnection,
    Locale,
    Member,
    MemberAccess,
    MemberDetail,
    OwnNotifications,
    PersonalNotifications,
    MetricRange,
    MetricSeries,
    MetricType,
    Modules,
    Overview,
    Page,
    ProblemCounts,
    ProblemDetail,
    ProblemSummary,
    Project,
    Queue,
    ScheduledTask,
    Service,
    Session,
    SetupCheck,
    SetupGate,
    SetupReport,
    SetupSuggestions,
    SystemSection,
    SystemStatus,
    SystemTest,
    SystemValue,
    SystemWorkspace,
    Updates,
    WorkspaceHealth,
    WorkspaceSettings,
} from './types';

export interface ProblemFilters {
    state?: string;
    severity?: string;
    kind?: string;
    project?: string;
    environment?: string;
    owner?: string;
    search?: string;
}

export type ProblemAction = 'acknowledge' | 'unmute' | 'resolve' | 'reopen' | 'issue' | 'fix';
export type ChannelInput = Omit<Channel, 'id' | 'lastDeliveredAt' | 'lastError'>;
export type CheckInput = Omit<Check, 'id' | 'lastStatus' | 'lastSummary' | 'lastRunAt'>;
export type ExportInput = Pick<Export, 'type' | 'name' | 'config' | 'isEnabled'>;
export type ProjectInput = Pick<Project, 'name' | 'platform' | 'observeOnly'>;
export type WithToken<T> = T & { token: string };

type Bare<T> = T | { data: T };

function unwrap<T extends object>(answer: Bare<T>): T {
    return 'data' in answer ? (answer.data as T) : (answer as T);
}

export const account = {
    session: async () => unwrap(await request<Bare<Session>>('GET', '/api/v1/session')),
    login: (body: { email: string; password: string; remember: boolean }) =>
        request<{ two_factor: boolean }>('POST', '/login', body),
    challenge: (body: { code: string } | { recovery_code: string }) =>
        request<undefined>('POST', '/two-factor-challenge', body),
    logout: () => request<undefined>('POST', '/logout'),
    setupGate: (signal?: AbortSignal) => requestData<SetupGate>('GET', '/api/v1/setup', undefined, signal),
    sendSetupCode: (code: string) => request<undefined>('POST', '/api/v1/setup/code', { code }),
    setup: (body: object) => request<unknown>('POST', '/api/v1/setup', body),
    forgotPassword: (email: string) => request<unknown>('POST', '/forgot-password', { email }),
    resetPassword: (body: object) => request<unknown>('POST', '/reset-password', body),
    invitation: (id: string, query: Query) =>
        requestData<Invitation>('GET', withQuery(`/api/v1/invitations/${id}`, query)),
    acceptInvitation: (id: string, query: Query, body: object) =>
        request<undefined>('POST', withQuery(`/api/v1/invitations/${id}`, query), body),
    updateProfile: (body: { name: string; email: string; locale?: Locale; current_password?: string }) =>
        request<unknown>('PUT', '/user/profile-information', body),
    confirmEmail: (query: Query) => request<undefined>('POST', withQuery('/api/v1/email-confirmation', query)),
    mailConfirmation: () => request<undefined>('POST', '/api/v1/email-confirmation/mail'),
    cancelEmailChange: () => request<undefined>('DELETE', '/api/v1/email-confirmation'),
    updatePassword: (body: object) => request<unknown>('PUT', '/user/password', body),
    confirmPassword: (password: string) => request<unknown>('POST', '/user/confirm-password', { password }),
    enableTwoFactor: () => request<unknown>('POST', '/user/two-factor-authentication'),
    disableTwoFactor: () => request<unknown>('DELETE', '/user/two-factor-authentication'),
    twoFactorQrCode: () => request<{ svg: string; url: string }>('GET', '/user/two-factor-qr-code'),
    confirmTwoFactor: (code: string) => request<unknown>('POST', '/user/confirmed-two-factor-authentication', { code }),
    recoveryCodes: () => request<string[]>('GET', '/user/two-factor-recovery-codes'),
    renewRecoveryCodes: () => request<unknown>('POST', '/user/two-factor-recovery-codes'),
    sessions: async (signal?: AbortSignal) =>
        (await request<Page<AccountSession>>('GET', '/api/v1/account/sessions', undefined, signal)).data,
    endSession: (id: string) => request<undefined>('DELETE', `/api/v1/account/sessions/${id}`),
    endOtherSessions: () => request<undefined>('DELETE', '/api/v1/account/sessions'),
};

const SYSTEM = '/api/v1/system';

export const systemApi = {
    section: (section: string, signal?: AbortSignal) =>
        requestData<SystemSection>('GET', `${SYSTEM}/settings/${section}`, undefined, signal),
    saveSection: (section: string, values: Record<string, SystemValue>) =>
        requestData<SystemSection>('PUT', `${SYSTEM}/settings/${section}`, values),
    resetSection: (section: string) => requestData<SystemSection>('DELETE', `${SYSTEM}/settings/${section}`),
    testSection: (section: string, values: Record<string, SystemValue>, input: Record<string, string>) =>
        requestData<SystemTest>('POST', `${SYSTEM}/settings/${section}/test`, { values, input }),
    setup: (signal?: AbortSignal) => requestData<SetupReport>('GET', `${SYSTEM}/setup`, undefined, signal),
    changeSetupStep: (step: string, state: 'skipped' | 'open') =>
        requestData<SetupReport>('PATCH', `${SYSTEM}/setup/${step}`, { state }),
    checkSetupStep: (step: string, signal?: AbortSignal) =>
        requestData<SetupCheck>('GET', `${SYSTEM}/setup/${step}/check`, undefined, signal),
    finishSetup: () => requestData<SetupReport>('POST', `${SYSTEM}/setup/finish`),
    suggestions: (step: string, signal?: AbortSignal) =>
        requestData<SetupSuggestions>(
            'GET',
            withQuery(`${SYSTEM}/setup/suggestions`, {
                step,
                origin: window.location.origin,
                timezone: browserTimeZone(),
            }),
            undefined,
            signal,
        ),
    status: (signal?: AbortSignal) => requestData<SystemStatus>('GET', `${SYSTEM}/status`, undefined, signal),
    workspaces: async (signal?: AbortSignal) =>
        (await request<Page<SystemWorkspace>>('GET', `${SYSTEM}/workspaces`, undefined, signal)).data,
    createWorkspace: (body: { name: string; locale: Locale; timezone: string }) =>
        requestData<SystemWorkspace>('POST', `${SYSTEM}/workspaces`, body),
    joinWorkspace: (id: number) => request<unknown>('POST', `${SYSTEM}/workspaces/${id}/join`),
    updates: (signal?: AbortSignal) => requestData<Updates>('GET', `${SYSTEM}/updates`, undefined, signal),
    checkUpdates: () => requestData<Updates>('POST', `${SYSTEM}/updates/check`),
    installUpdate: (version: string) => requestData<Updates>('POST', `${SYSTEM}/updates/install`, { version }),
    cancelUpdate: () => requestData<Updates>('DELETE', `${SYSTEM}/updates/run`),
    audit: (cursor: string | null, signal?: AbortSignal) =>
        request<Page<AuditEntry>>('GET', withQuery(`${SYSTEM}/audit`, { cursor }), undefined, signal),
};

export interface NewMember extends Partial<MemberAccess> {
    name: string;
    email: string;
    source?: AccountSource;
    username?: string;
}

export function workspaceApi(workspace: string) {
    const root = `/api/v1/workspaces/${encodeURIComponent(workspace)}`;

    return {
        overview: (signal?: AbortSignal) => requestData<Overview>('GET', `${root}/overview`, undefined, signal),
        health: (signal?: AbortSignal) => requestData<WorkspaceHealth>('GET', `${root}/health`, undefined, signal),
        problems: (filters: ProblemFilters, cursor: string | null, signal?: AbortSignal) =>
            request<Page<ProblemSummary, { counts: ProblemCounts }>>(
                'GET',
                withQuery(`${root}/problems`, { ...filters, cursor }),
                undefined,
                signal,
            ),
        problem: (id: number, signal?: AbortSignal) =>
            requestData<ProblemDetail>('GET', `${root}/problems/${id}`, undefined, signal),
        problemEvents: (id: number, cursor: string | null, signal?: AbortSignal) =>
            request<Page<EventSummary>>(
                'GET',
                withQuery(`${root}/problems/${id}/events`, { cursor }),
                undefined,
                signal,
            ),
        act: (id: number, action: ProblemAction) =>
            requestData<ProblemDetail>('POST', `${root}/problems/${id}/${action}`),
        mute: (id: number, minutes: number | null) =>
            requestData<ProblemDetail>('POST', `${root}/problems/${id}/mute`, { minutes }),
        assign: (id: number, userId: number | null) =>
            requestData<ProblemDetail>('POST', `${root}/problems/${id}/assign`, { userId }),
        comment: (id: number, text: string) =>
            requestData<ProblemDetail>('POST', `${root}/problems/${id}/comment`, { text }),

        projects: async (signal?: AbortSignal) =>
            (await request<Page<Project>>('GET', `${root}/projects`, undefined, signal)).data,
        project: (slug: string, signal?: AbortSignal) =>
            requestData<Project>('GET', `${root}/projects/${slug}`, undefined, signal),
        environment: (id: number, signal?: AbortSignal) =>
            requestData<EnvironmentDetail>('GET', `${root}/environments/${id}`, undefined, signal),
        metrics: (
            id: number,
            query: { type: MetricType; range: MetricRange; group?: string | null },
            signal?: AbortSignal,
        ) =>
            requestData<MetricSeries>('GET', withQuery(`${root}/environments/${id}/metrics`, query), undefined, signal),
        groups: (
            id: number,
            query: { type: MetricType; range: MetricRange; sort: GroupSort; search?: string; cursor?: string | null },
            signal?: AbortSignal,
        ) =>
            request<Page<GroupSummary>>(
                'GET',
                withQuery(`${root}/environments/${id}/groups`, query),
                undefined,
                signal,
            ),
        queues: async (id: number, signal?: AbortSignal) =>
            (await request<Page<Queue>>('GET', `${root}/environments/${id}/queues`, undefined, signal)).data,
        tasks: async (id: number, signal?: AbortSignal) =>
            (await request<Page<ScheduledTask>>('GET', `${root}/environments/${id}/tasks`, undefined, signal)).data,
        events: (
            id: number,
            query: { type?: string; group?: string; status?: string; cursor?: string | null },
            signal?: AbortSignal,
        ) =>
            request<Page<EventSummary>>(
                'GET',
                withQuery(`${root}/environments/${id}/events`, query),
                undefined,
                signal,
            ),
        event: (id: string, signal?: AbortSignal) =>
            requestData<EventDetail>('GET', `${root}/events/${id}`, undefined, signal),

        createProject: (body: ProjectInput) => requestData<Project>('POST', `${root}/projects`, body),
        updateProject: (slug: string, body: Partial<ProjectInput>) =>
            requestData<Project>('PATCH', `${root}/projects/${slug}`, body),
        deleteProject: (slug: string) => request<undefined>('DELETE', `${root}/projects/${slug}`),
        createEnvironment: (slug: string, body: { name: string; isProduction: boolean }) =>
            requestData<WithToken<EnvironmentDetail>>('POST', `${root}/projects/${slug}/environments`, body),
        updateEnvironment: (
            id: number,
            body: { name?: string; isProduction?: boolean; limits?: Record<string, number> },
        ) => requestData<EnvironmentDetail>('PATCH', `${root}/environments/${id}`, body),
        deleteEnvironment: (id: number) => request<undefined>('DELETE', `${root}/environments/${id}`),
        renewEnvironmentToken: async (id: number) =>
            unwrap(await request<Bare<{ token: string }>>('POST', `${root}/environments/${id}/token`)),
        quietEnvironment: (id: number, minutes: number) =>
            request<unknown>('POST', `${root}/environments/${id}/quiet`, { minutes }),
        updateService: (id: number, body: Partial<Pick<Service, 'name' | 'expectedEverySeconds' | 'dependsOn'>>) =>
            request<unknown>('PATCH', `${root}/services/${id}`, body),
        deleteService: (id: number) => request<undefined>('DELETE', `${root}/services/${id}`),

        checks: async (environmentId: number, signal?: AbortSignal) =>
            (await request<Page<Check>>('GET', `${root}/environments/${environmentId}/checks`, undefined, signal)).data,
        createCheck: (environmentId: number, body: CheckInput) =>
            requestData<Check>('POST', `${root}/environments/${environmentId}/checks`, body),
        updateCheck: (id: number, body: Partial<CheckInput>) =>
            requestData<Check>('PATCH', `${root}/checks/${id}`, body),
        deleteCheck: (id: number) => request<undefined>('DELETE', `${root}/checks/${id}`),

        channels: async (signal?: AbortSignal) =>
            (await request<Page<Channel>>('GET', `${root}/channels`, undefined, signal)).data,
        createChannel: (body: ChannelInput) => requestData<Channel>('POST', `${root}/channels`, body),
        updateChannel: (id: number, body: Partial<ChannelInput>) =>
            requestData<Channel>('PATCH', `${root}/channels/${id}`, body),
        deleteChannel: (id: number) => request<undefined>('DELETE', `${root}/channels/${id}`),
        testChannel: (id: number) => request<undefined>('POST', `${root}/channels/${id}/test`),

        issueConnection: async (slug: string, signal?: AbortSignal) =>
            (await requestData<IssueConnection | null>(
                'GET',
                `${root}/projects/${slug}/issue-connection`,
                undefined,
                signal,
            )) ?? null,
        saveIssueConnection: (slug: string, body: Pick<IssueConnection, 'type' | 'config' | 'isEnabled'>) =>
            requestData<IssueConnection>('PUT', `${root}/projects/${slug}/issue-connection`, body),
        deleteIssueConnection: (slug: string) =>
            request<undefined>('DELETE', `${root}/projects/${slug}/issue-connection`),

        exports: async (signal?: AbortSignal) =>
            (await request<Page<Export>>('GET', `${root}/exports`, undefined, signal)).data,
        createExport: (body: ExportInput) => requestData<WithToken<Export>>('POST', `${root}/exports`, body),
        updateExport: (id: number, body: Partial<ExportInput>) =>
            requestData<Export>('PATCH', `${root}/exports/${id}`, body),
        deleteExport: (id: number) => request<undefined>('DELETE', `${root}/exports/${id}`),
        renewExportToken: async (id: number) =>
            unwrap(await request<Bare<{ token: string }>>('POST', `${root}/exports/${id}/token`)),

        members: async (signal?: AbortSignal) =>
            (await request<Page<Member>>('GET', `${root}/members`, undefined, signal)).data,
        createMember: (body: NewMember) => requestData<InvitedMember>('POST', `${root}/members`, body),
        updateMember: (id: number, body: Partial<MemberAccess> & { isBlocked?: boolean }) =>
            requestData<Member>('PATCH', `${root}/members/${id}`, body),
        member: (id: number, signal?: AbortSignal) =>
            requestData<MemberDetail>('GET', `${root}/members/${id}`, undefined, signal),
        updateMemberAccount: (id: number, body: AccountChange) =>
            requestData<MemberDetail & { resetUrl?: string | null }>('PATCH', `${root}/members/${id}/account`, body),
        sendPasswordLink: (id: number) =>
            requestData<{ isMailed: boolean; url: string | null }>(
                'POST',
                `${root}/members/${id}/account/password-link`,
            ),
        resetMemberTwoFactor: (id: number) => request<undefined>('DELETE', `${root}/members/${id}/account/two-factor`),
        endMemberSession: (id: number, session: string | null) =>
            request<undefined>(
                'DELETE',
                `${root}/members/${id}/account/sessions${session === null ? '' : `/${session}`}`,
            ),
        directoryPeople: async (search: string, signal?: AbortSignal) =>
            (
                await request<Page<DirectoryPerson>>(
                    'GET',
                    withQuery(`${root}/directory/people`, { search }),
                    undefined,
                    signal,
                )
            ).data,
        audit: (member: number | null, cursor: string | null, signal?: AbortSignal) =>
            request<Page<AuditEntry>>('GET', withQuery(`${root}/audit`, { member, cursor }), undefined, signal),
        ownNotifications: (signal?: AbortSignal) =>
            requestData<OwnNotifications>('GET', `${root}/notifications/mine`, undefined, signal),
        updateOwnNotifications: (body: PersonalNotifications) =>
            requestData<OwnNotifications>('PATCH', `${root}/notifications/mine`, body),
        deleteMember: (id: number) => request<undefined>('DELETE', `${root}/members/${id}`),

        settings: (signal?: AbortSignal) =>
            requestData<WorkspaceSettings>('GET', `${root}/settings`, undefined, signal),
        updateSettings: (body: Partial<WorkspaceSettings>) =>
            requestData<WorkspaceSettings>('PATCH', `${root}/settings`, body),
        modules: async (signal?: AbortSignal) =>
            unwrap(await request<Bare<Modules>>('GET', `${root}/modules`, undefined, signal)),
    };
}

export type WorkspaceApi = ReturnType<typeof workspaceApi>;

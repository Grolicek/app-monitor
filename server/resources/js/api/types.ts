export type Status = 'ok' | 'warning' | 'critical' | 'silent' | 'unknown';
export type Severity = 'warning' | 'critical';
export type ProblemState = 'open' | 'acknowledged' | 'muted' | 'resolved';
export type Role = 'owner' | 'member' | 'viewer';
export type { Locale } from '@/i18n/languages';
import type { Locale } from '@/i18n/languages';
export type AccountSource = 'local' | 'directory' | 'sso';
export type MetricType = 'request' | 'job_attempt' | 'scheduled_task';
export type MetricRange = '1h' | '24h' | '7d' | '30d';
export type GroupSort = 'count' | 'failures' | 'p95';

export interface Page<T, M = object> {
    data: T[];
    meta: { nextCursor: string | null } & M;
}

export interface User {
    id: number;
    name: string;
    email: string;
    isEmailConfirmed: boolean;
    pendingEmail: string | null;
    locale: Locale;
    twoFactorEnabled: boolean;
    isAdministrator: boolean;
    source: AccountSource;
    mustEnableTwoFactor: boolean;
}

export interface WorkspaceAccess {
    id: number;
    slug: string;
    name: string;
    role: Role;
}

/** A place outside this server that keeps passwords. */
export interface SignInPlace {
    enabled: boolean;
    label: string | null;
    passwordUrl: string | null;
}

export interface Session {
    product: { name: string; slug: string };
    user: User | null;
    workspaces: WorkspaceAccess[];
    oidc: SignInPlace;
    signIn: { password: boolean; directory: SignInPlace; usesUsername: boolean };
    mailEnabled: boolean;
    setupRequired: boolean;
    isSetupOpen: boolean;
    /** Where the images of this server come from, as owner/name. */
    repository: string | null;
}

export interface HealthFinding {
    key: string;
    since: string | null;
}

export interface WorkspaceHealth {
    findings: HealthFinding[];
}

export interface Place {
    projectSlug: string;
    projectName: string;
    environmentId: number;
    environmentName: string;
    isProduction: boolean;
}

export interface EnvironmentSummary extends Place {
    status: Status;
    lastEventAt: string | null;
    release: string | null;
    openProblems: { critical: number; warning: number };
    services: { id: number; name: string; status: Status }[];
    activityStartsAt: string;
    activity: number[];
    failures: number[];
    requestsPerMinute: number | null;
    errorPercent: number | null;
    p95: number | null;
}

export interface PersonReference {
    id: number;
    name: string;
}

export interface ProblemSummary {
    id: number;
    title: string;
    kind: string;
    severity: Severity;
    state: ProblemState;
    occurrences: number;
    regressions: number;
    firstSeenAt: string;
    lastSeenAt: string;
    openedAt: string;
    place: Place;
    service: { id: number; name: string } | null;
    owner: PersonReference | null;
    issue: { url: string; externalId: string; isOpen: boolean } | null;
    affected: number;
}

export interface TraceFrame {
    file: string;
    source: string;
    code: Record<string, string> | null;
    isApplication: boolean;
}

export interface Fact {
    label: string;
    value: string;
}

export interface ProblemActivity {
    id: number;
    type: string;
    user: PersonReference | null;
    data: Record<string, unknown>;
    createdAt: string;
}

export interface ProblemDetail extends ProblemSummary {
    release: string | null;
    mutedUntil: string | null;
    resolvedAt: string | null;
    context: {
        message?: string;
        exceptionClass?: string;
        file?: string;
        line?: number;
        trace?: TraceFrame[];
        facts?: Fact[];
    };
    histogram: { startsAt: string; count: number }[];
    children: ProblemSummary[];
    parent: ProblemSummary | null;
    activities: ProblemActivity[];
    can: { act: boolean; createIssue: boolean; proposeFix: boolean };
}

export interface ReleaseMark {
    version: string;
    deployedAt: string;
}

export interface Overview {
    status: Status;
    counts: { critical: number; warning: number; environments: number; services: number; silentServices: number };
    problems: ProblemSummary[];
    environments: EnvironmentSummary[];
    releases: (ReleaseMark & { place: Place })[];
}

export interface ProblemCounts {
    unresolved: number;
    critical: number;
    warning: number;
    mine: number;
}

export interface Project {
    id: number;
    slug: string;
    name: string;
    platform: string;
    observeOnly: boolean;
    environments: EnvironmentSummary[];
}

export interface HealthCheckResult {
    name: string;
    status: Status;
    value: string | null;
    output: string | null;
}

export interface Service {
    id: number;
    name: string;
    slug: string;
    kind: string;
    status: Status;
    statusSince: string | null;
    lastSeenAt: string | null;
    expectedEverySeconds: number | null;
    release: string | null;
    quietUntil: string | null;
    dependsOn: number[];
    health: HealthCheckResult[];
}

export interface EnvironmentDetail extends EnvironmentSummary {
    tokenHint: string;
    quietUntil: string | null;
    limits: Record<string, number>;
    defaultLimits: Record<string, number>;
    serviceList: Service[];
}

export interface MetricPoint {
    startsAt: string;
    count: number;
    failures: number;
    averageMs: number | null;
    p95: number | null;
}

export interface MetricSeries {
    resolutionSeconds: number;
    points: MetricPoint[];
    totals: { count: number; failures: number; averageMs: number | null; p95: number | null };
    releases?: ReleaseMark[];
}

export interface GroupSummary {
    groupHash: string;
    name: string;
    count: number;
    failures: number;
    averageMs: number | null;
    p95: number | null;
    lastSeenAt: string;
}

export interface Queue {
    id: number;
    connection: string;
    name: string;
    status: Status;
    waiting: number;
    delayed: number;
    reserved: number;
    oldestDueSeconds: number;
    failuresLastHour: number;
    measuredAt: string | null;
    samples: { measuredAt: string; waiting: number }[];
}

export interface ScheduledTask {
    id: number;
    groupHash: string;
    name: string;
    cron: string;
    timezone: string;
    status: Status;
    lastStatus: string | null;
    lastRunAt: string | null;
    lastDurationMs: number | null;
    runningSince: string | null;
    nextDueAt: string | null;
    consecutiveFailures: number;
}

export interface EventSummary {
    id: number;
    type: string;
    name: string;
    status: string | null;
    statusCode: number | null;
    durationMs: number | null;
    occurredAt: string;
    host: string | null;
    release: string | null;
    traceId: string | null;
}

export interface EventDetail extends EventSummary {
    payload: Record<string, unknown>;
    related: EventSummary[];
}

export type ConfigValue = string | number | boolean | string[] | number[] | null;
export type ModuleConfig = Record<string, ConfigValue>;

export interface ModuleField {
    name: string;
    type:
        | 'text'
        | 'secret'
        | 'url'
        | 'email_list'
        | 'number'
        | 'boolean'
        | 'select'
        | 'project_list'
        | 'environment_list';
    required: boolean;
    options?: string[];
    default?: ConfigValue;
    isAddress?: boolean;
}

export interface ModuleForm {
    key: string;
    fields: ModuleField[];
}

export interface Modules {
    channels: ModuleForm[];
    checks: ModuleForm[];
    issueTrackers: ModuleForm[];
    exporters: ModuleForm[];
}

export interface Check {
    id: number;
    type: string;
    name: string;
    config: ModuleConfig;
    serviceId: number | null;
    intervalSeconds: number;
    isEnabled: boolean;
    lastStatus: Status | null;
    lastSummary: string | null;
    lastRunAt: string | null;
}

export interface Channel {
    id: number;
    type: string;
    name: string;
    config: ModuleConfig;
    minimumSeverity: Severity;
    projectIds: number[] | null;
    isEscalation: boolean;
    isEnabled: boolean;
    lastDeliveredAt: string | null;
    lastError: string | null;
}

export interface IssueConnection {
    type: string;
    config: ModuleConfig;
    isEnabled: boolean;
    lastError: string | null;
}

export interface Export {
    id: number;
    type: string;
    name: string;
    config: ModuleConfig;
    tokenHint: string;
    isEnabled: boolean;
    summarizedAt: string | null;
    lastReadAt: string | null;
}

export interface Member {
    id: number;
    user: { id: number; name: string; email: string };
    role: Role;
    source: AccountSource;
    isAdministrator: boolean;
    isPending?: boolean;
    isBlocked: boolean;
    projectIds: number[] | null;
    hasTwoFactor: boolean;
    lastSeenAt: string | null;
    invitedAt: string | null;
    notifications: PersonalNotifications;
}

export interface AccountSession {
    id: string;
    ip: string | null;
    browser: string | null;
    system: string | null;
    lastActiveAt: string;
    isCurrent: boolean;
}

export interface MemberDetail extends Member {
    account: {
        username: string | null;
        locale: Locale;
        isEmailConfirmed: boolean;
        createdAt: string;
        directorySyncedAt: string | null;
        isSsoLinked: boolean;
        workspaces: string[] | null;
    };
    sessions: AccountSession[];
    can: { manageAccount: boolean; changeSource: boolean; setAdministrator: boolean; remove: boolean };
    /** Nothing may take the local password, the right or the access from this person. */
    isLastLocalAdministrator: boolean;
    sources: AccountSource[];
}

export interface AccountChange {
    name?: string;
    email?: string;
    source?: AccountSource;
    username?: string | null;
    isAdministrator?: boolean;
}

export interface DirectoryPerson {
    username: string;
    name: string;
    email: string;
    isMember: boolean;
}

export interface AuditEntry {
    id: number;
    action: string;
    actor: PersonReference | null;
    subject: { type: string; id: number | null; name: string } | null;
    changes: { field: string; before: unknown; after: unknown }[];
    ip: string | null;
    createdAt: string;
}

export type SystemValue = string | number | boolean | string[] | number[] | { group: string; role: Role }[] | null;

export interface SystemSection {
    section: string;
    values: Record<string, SystemValue>;
    secrets: Record<string, boolean>;
    origins: Record<string, 'interface' | 'server' | 'default'>;
    updatedAt: string | null;
    updatedBy: PersonReference | null;
}

export interface SystemTest {
    isOk: boolean;
    message: string;
    details: { label: string; value: string }[];
}

export interface SetupGate {
    isRequired: boolean;
    needsCode: boolean;
    isCodeReady: boolean;
    command: string | null;
}

export type SetupStepState = 'done' | 'skipped' | 'open';

export interface SetupReport {
    steps: { key: string; state: SetupStepState; isRequired: boolean }[];
    finishedAt: string | null;
}

export interface SetupCheck {
    key: string;
    status: Status;
    message: string;
}

/** Values the server found, by section and field, with the place each one comes from. */
export type SetupSuggestions = Record<string, Record<string, { value: SystemValue; from: string }>>;

export interface SystemStatus {
    version: string;
    startedChecks: { key: string; status: Status; value: string | null; at: string | null }[];
    facts: { key: string; value: string | number | null }[];
}

export type UpdateStep = 'download' | 'backup' | 'prepare' | 'switch' | 'verify';

export interface UpdateRun {
    id: number;
    from: string;
    to: string;
    status: 'waiting' | 'running' | 'succeeded' | 'returned' | 'failed';
    step: UpdateStep | null;
    trigger: 'person' | 'automatic';
    requestedBy: PersonReference | null;
    message: string | null;
    backup: { name: string; bytes: number } | null;
    startedAt: string | null;
    finishedAt: string | null;
}

export interface Updates {
    version: string;
    isReleased: boolean;
    updater: {
        isConnected: boolean;
        seenAt: string | null;
        engine: string | null;
        version: string | null;
        command: string | null;
    };
    available: { version: string; notes: string; publishedAt: string | null } | null;
    checkedAt: string | null;
    checkError: string | null;
    isChecking: boolean;
    nextWindowAt: string | null;
    run: UpdateRun | null;
    runs: UpdateRun[];
}

export interface SystemWorkspace {
    id: number;
    slug: string;
    name: string;
    users: number;
    projects: number;
    role: Role | null;
    createdAt: string;
}

export interface PersonalNotifications {
    isEnabled: boolean;
    minimumSeverity: Severity;
    projectIds: number[] | null;
}

export interface OwnNotifications extends PersonalNotifications {
    email: string;
    isMailReady: boolean;
}

export interface MemberAccess {
    role: Role;
    projectIds: number[] | null;
    notifications: PersonalNotifications;
}

export interface WorkspaceSettings {
    name: string;
    locale: Locale;
    timezone: string;
    digestTime: string;
}

export interface InvitedMember extends Member {
    inviteUrl: string | null;
    isMailed: boolean;
}

export interface Invitation {
    workspaceName: string;
    name: string;
    email: string;
    hasAccount: boolean;
    expiresAt: string;
}

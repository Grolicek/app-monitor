import type {
    Channel,
    Check,
    EnvironmentDetail,
    EnvironmentSummary,
    EventDetail,
    EventSummary,
    Export,
    GroupSummary,
    IssueConnection,
    Member,
    MetricSeries,
    Modules,
    Overview,
    Place,
    ProblemDetail,
    ProblemSummary,
    Project,
    Queue,
    ScheduledTask,
    Service,
    Session,
    Status,
    TraceFrame,
} from '@/api/types';

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const now = Date.now();
export const ago = (milliseconds: number): string => new Date(now - milliseconds).toISOString();

const shop: Place = {
    projectSlug: 'shop',
    projectName: 'Shop',
    environmentId: 1,
    environmentName: 'production',
    isProduction: true,
};
const shopStaging: Place = { ...shop, environmentId: 2, environmentName: 'staging', isProduction: false };
const billing: Place = {
    projectSlug: 'billing',
    projectName: 'Billing',
    environmentId: 3,
    environmentName: 'production',
    isProduction: true,
};
const warehouse: Place = {
    projectSlug: 'warehouse',
    projectName: 'Warehouse',
    environmentId: 4,
    environmentName: 'production',
    isProduction: true,
};
const gateway: Place = {
    projectSlug: 'sms-gateway',
    projectName: 'SMS gateway',
    environmentId: 5,
    environmentName: 'production',
    isProduction: true,
};

function daily(peak: number, seed: number, floor = 0.06): number[] {
    return Array.from({ length: 24 }, (_, index) => {
        const hour = new Date(now - (23 - index) * HOUR).getHours();
        const day = Math.exp(-((hour - 11) ** 2) / 14) + 0.75 * Math.exp(-((hour - 15.5) ** 2) / 12);
        const wobble = 0.86 + 0.28 * Math.abs(Math.sin((index + 1) * seed));

        return Math.round(peak * (floor + day * 0.8) * wobble);
    });
}

const quiet = (values: Record<number, number>): number[] =>
    Array.from({ length: 24 }, (_, index) => values[index] ?? 0);

export const services: Service[] = [
    {
        id: 11,
        name: 'Web',
        slug: 'web',
        kind: 'app',
        status: 'ok',
        statusSince: ago(9 * DAY),
        lastSeenAt: ago(12_000),
        expectedEverySeconds: 60,
        release: 'v4.18.2',
        quietUntil: null,
        dependsOn: [14, 15],
        health: [{ name: 'Response', status: 'ok', value: '38 ms', output: null }],
    },
    {
        id: 12,
        name: 'Queue worker',
        slug: 'worker',
        kind: 'worker',
        status: 'critical',
        statusSince: ago(3.6 * HOUR),
        lastSeenAt: ago(8000),
        expectedEverySeconds: 60,
        release: 'v4.18.2',
        quietUntil: null,
        dependsOn: [14, 15, 16],
        health: [
            {
                name: 'Mail server',
                status: 'critical',
                value: 'no answer',
                output: 'Connection to mail.internal on port 587 timed out after 10 seconds.',
            },
            { name: 'Memory', status: 'ok', value: '212 MB', output: null },
        ],
    },
    {
        id: 13,
        name: 'Scheduler',
        slug: 'scheduler',
        kind: 'scheduler',
        status: 'ok',
        statusSince: ago(9 * DAY),
        lastSeenAt: ago(41_000),
        expectedEverySeconds: 60,
        release: 'v4.18.2',
        quietUntil: null,
        dependsOn: [14],
        health: [],
    },
    {
        id: 14,
        name: 'PostgreSQL',
        slug: 'postgres',
        kind: 'database',
        status: 'ok',
        statusSince: ago(31 * DAY),
        lastSeenAt: ago(15_000),
        expectedEverySeconds: 60,
        release: null,
        quietUntil: null,
        dependsOn: [],
        health: [
            { name: 'Connections', status: 'ok', value: '34 of 200', output: null },
            { name: 'Replication delay', status: 'ok', value: '0.4 s', output: null },
        ],
    },
    {
        id: 15,
        name: 'Redis',
        slug: 'redis',
        kind: 'cache',
        status: 'warning',
        statusSince: ago(5 * HOUR),
        lastSeenAt: ago(15_000),
        expectedEverySeconds: 60,
        release: null,
        quietUntil: null,
        dependsOn: [],
        health: [{ name: 'Memory', status: 'warning', value: '91%', output: 'Keys are evicted above 95%.' }],
    },
    {
        id: 16,
        name: 'Mail server',
        slug: 'mail',
        kind: 'service',
        status: 'silent',
        statusSince: ago(3.6 * HOUR),
        lastSeenAt: ago(3.6 * HOUR),
        expectedEverySeconds: 60,
        release: null,
        quietUntil: null,
        dependsOn: [],
        health: [],
    },
];

function summary(place: Place, status: Status, extra: Partial<EnvironmentSummary>): EnvironmentSummary {
    return {
        ...place,
        status,
        lastEventAt: ago(9000),
        release: 'v1.0.0',
        openProblems: { critical: 0, warning: 0 },
        services: [],
        activityStartsAt: new Date((Math.floor(now / HOUR) - 23) * HOUR).toISOString(),
        activity: daily(4000, 1.7),
        failures: quiet({}),
        requestsPerMinute: 64,
        errorPercent: 0,
        p95: 210,
        ...extra,
    };
}

export const brokenEnvironments: EnvironmentSummary[] = [
    summary(shop, 'critical', {
        release: 'v4.18.2',
        activity: daily(9200, 2.1),
        failures: quiet({ 3: 2, 9: 1, 20: 46, 21: 88, 22: 131, 23: 74 }),
        openProblems: { critical: 2, warning: 1 },
        requestsPerMinute: 148,
        errorPercent: 3.4,
        p95: 842,
        services: services.map(({ id, name, status }) => ({ id, name, status })),
    }),
    summary(gateway, 'silent', {
        release: '0.9.4',
        lastEventAt: ago(1.4 * HOUR),
        activity: daily(620, 0.9, 0.3).map((value, index) => (index > 21 ? 0 : value)),
        openProblems: { critical: 1, warning: 0 },
        requestsPerMinute: 0,
        errorPercent: null,
        p95: null,
        services: [{ id: 51, name: 'Gateway', status: 'silent' }],
    }),
    summary(billing, 'warning', {
        release: '2026.12.3',
        activity: daily(2100, 1.3, 0.12),
        failures: quiet({ 6: 4, 12: 1, 18: 2 }),
        openProblems: { critical: 0, warning: 2 },
        requestsPerMinute: 31.4,
        errorPercent: 0.2,
        p95: 1240,
        services: [{ id: 31, name: 'Web', status: 'ok' }],
    }),
    summary(warehouse, 'ok', {
        release: 'v2.7.0',
        activity: daily(3400, 0.6, 0.02),
        requestsPerMinute: 52,
        errorPercent: 0,
        p95: 96,
        services: [{ id: 41, name: 'Web', status: 'ok' }],
    }),
    summary(shopStaging, 'ok', {
        release: 'v4.19.0-rc.1',
        activity: daily(180, 2.9, 0),
        failures: quiet({ 15: 3 }),
        requestsPerMinute: 2.1,
        errorPercent: 0,
        p95: 320,
    }),
];

function calm(environment: EnvironmentSummary): EnvironmentSummary {
    return {
        ...environment,
        status: 'ok',
        lastEventAt: ago(9000),
        openProblems: { critical: 0, warning: 0 },
        failures: quiet({ 8: 1 }),
        activity: environment.activity.map((value) => (value === 0 ? 40 : value)),
        errorPercent: 0,
        requestsPerMinute: environment.requestsPerMinute || 9.2,
        p95: environment.p95 ?? 140,
        services: environment.services.map((service) => ({ ...service, status: 'ok' as const })),
    };
}

const jana = { id: 1, name: 'Jana Demo' };
const peter = { id: 2, name: 'Peter Novák' };

function problem(id: number, title: string, place: Place, extra: Partial<ProblemSummary>): ProblemSummary {
    return {
        id,
        title,
        kind: 'exception',
        severity: 'warning',
        state: 'open',
        occurrences: 1,
        regressions: 0,
        firstSeenAt: ago(5 * HOUR),
        lastSeenAt: ago(12 * MINUTE),
        openedAt: ago(5 * HOUR),
        place,
        service: null,
        owner: null,
        issue: null,
        affected: 0,
        ...extra,
    };
}

export const problems: ProblemSummary[] = [
    problem(101, 'SendInvoiceMail fails: Connection to mail.internal:587 timed out', shop, {
        kind: 'failed_job',
        severity: 'critical',
        occurrences: 341,
        firstSeenAt: ago(3.6 * HOUR),
        openedAt: ago(3.6 * HOUR),
        lastSeenAt: ago(40_000),
        service: { id: 12, name: 'Queue worker' },
        affected: 2,
    }),
    problem(102, 'SMS gateway stopped reporting', gateway, {
        kind: 'silence',
        severity: 'critical',
        openedAt: ago(1.4 * HOUR),
        firstSeenAt: ago(1.4 * HOUR),
        lastSeenAt: ago(30_000),
        service: { id: 51, name: 'Gateway' },
    }),
    problem(103, 'Checkout answers with server errors, 3.4% of requests', shop, {
        kind: 'server_errors',
        severity: 'critical',
        state: 'acknowledged',
        occurrences: 58,
        owner: peter,
        openedAt: ago(2.2 * HOUR),
        lastSeenAt: ago(3 * MINUTE),
    }),
    problem(104, 'Undefined array key "vat_rate" in InvoiceTotals', billing, {
        occurrences: 7,
        regressions: 1,
        openedAt: ago(17 * HOUR),
        firstSeenAt: ago(12 * DAY),
        lastSeenAt: ago(5.5 * HOUR),
        issue: { url: 'https://git.example.com/billing/issues/218', externalId: '#218', isOpen: true },
    }),
    problem(105, 'GET /reports/turnover is slow, slowest 5% take 4.2 s', billing, {
        kind: 'slow_route',
        occurrences: 3,
        openedAt: ago(20 * HOUR),
        lastSeenAt: ago(50 * MINUTE),
    }),
    problem(106, 'Certificate of shop.example.com expires in 18 days', shop, {
        kind: 'certificate',
        openedAt: ago(3 * DAY),
        firstSeenAt: ago(3 * DAY),
        lastSeenAt: ago(1 * HOUR),
        owner: jana,
        state: 'acknowledged',
    }),
];
const affected: ProblemSummary[] = [
    problem(111, 'Queue mail does not move, oldest job waits 3 h', shop, {
        kind: 'stuck_queue',
        severity: 'critical',
        service: { id: 12, name: 'Queue worker' },
        openedAt: ago(3.4 * HOUR),
    }),
    problem(112, 'Scheduled task reminders:send failed', shop, {
        kind: 'scheduled_task',
        openedAt: ago(1 * HOUR),
        service: { id: 13, name: 'Scheduler' },
    }),
];
export const settled: ProblemSummary[] = [
    problem(120, 'Deadlock while updating stock levels', warehouse, {
        state: 'resolved',
        occurrences: 12,
        openedAt: ago(6 * DAY),
        lastSeenAt: ago(5 * DAY),
    }),
    problem(121, 'Import of the price list is late', warehouse, {
        state: 'muted',
        kind: 'scheduled_task',
        occurrences: 4,
        openedAt: ago(2 * DAY),
        lastSeenAt: ago(8 * HOUR),
    }),
];

export function overview(scenario: 'broken' | 'warning' | 'calm' | 'empty' | 'handled'): Overview {
    if (scenario === 'empty') {
        return {
            status: 'unknown',
            counts: { critical: 0, warning: 0, environments: 0, services: 0, silentServices: 0 },
            problems: [],
            environments: [],
            releases: [],
        };
    }

    const isBroken = scenario === 'broken';
    const list =
        scenario === 'calm'
            ? []
            : scenario === 'warning'
              ? problems.filter((entry) => entry.severity === 'warning')
              : isBroken
                ? problems
                : problems.filter((entry) => entry.state === 'acknowledged');

    return {
        status: isBroken ? 'critical' : 'ok',
        counts: {
            critical: list.filter((entry) => entry.severity === 'critical').length,
            warning: list.filter((entry) => entry.severity === 'warning').length,
            environments: 5,
            services: 9,
            silentServices: isBroken ? 2 : 0,
        },
        problems: list,
        environments: isBroken
            ? brokenEnvironments
            : scenario === 'warning'
              ? brokenEnvironments.map((entry) => (entry.environmentId === 3 ? entry : calm(entry)))
              : brokenEnvironments.map(calm),
        releases: [
            { version: 'v4.18.2', place: shop, deployedAt: ago(4.1 * HOUR) },
            { version: 'v4.19.0-rc.1', place: shopStaging, deployedAt: ago(9 * HOUR) },
            { version: '2026.12.3', place: billing, deployedAt: ago(18 * HOUR) },
            { version: 'v2.7.0', place: warehouse, deployedAt: ago(4 * DAY) },
        ],
    };
}

const trace: TraceFrame[] = [
    {
        file: 'vendor/symfony/mailer/Transport/Smtp/Stream/SocketStream.php:154',
        source: 'Symfony\\Component\\Mailer\\Transport\\Smtp\\Stream\\SocketStream->initialize()',
        code: null,
        isApplication: false,
    },
    {
        file: 'vendor/symfony/mailer/Transport/Smtp/SmtpTransport.php:279',
        source: 'Symfony\\Component\\Mailer\\Transport\\Smtp\\SmtpTransport->start()',
        code: null,
        isApplication: false,
    },
    {
        file: 'vendor/laravel/framework/src/Illuminate/Mail/Mailer.php:584',
        source: 'Illuminate\\Mail\\Mailer->sendSymfonyMessage()',
        code: null,
        isApplication: false,
    },
    {
        file: 'app/Billing/InvoiceMailer.php:47',
        source: 'App\\Billing\\InvoiceMailer->send()',
        isApplication: true,
        code: {
            '43': "        $invoice->loadMissing(['customer', 'lines']);",
            '44': '',
            '45': '        $message = new InvoiceMail($invoice, $this->pdf->render($invoice));',
            '46': '',
            '47': '        Mail::to($invoice->customer->email)->send($message);',
            '48': '',
            '49': "        $invoice->update(['sent_at' => now()]);",
            '50': '    }',
        },
    },
    {
        file: 'app/Jobs/SendInvoiceMail.php:31',
        source: 'App\\Jobs\\SendInvoiceMail->handle()',
        isApplication: true,
        code: {
            '29': '    public function handle(InvoiceMailer $mailer): void',
            '30': '    {',
            '31': '        $mailer->send($this->invoice);',
            '32': '    }',
        },
    },
    ...Array.from({ length: 11 }, (_, index) => ({
        file: `vendor/laravel/framework/src/Illuminate/Queue/Worker.php:${441 - index * 23}`,
        source: 'Illuminate\\Queue\\Worker->process()',
        code: null,
        isApplication: false,
    })),
    { file: 'artisan:16', source: 'main', code: null, isApplication: true },
];

export function detail(id: number): ProblemDetail | null {
    const found = [...problems, ...affected, ...settled].find((entry) => entry.id === id);

    if (found === undefined) {
        return null;
    }

    const hasTrace = found.kind === 'exception' || found.kind === 'failed_job';

    return {
        ...found,
        release: 'v4.18.2',
        mutedUntil: found.state === 'muted' ? new Date(now + 3 * DAY).toISOString() : null,
        resolvedAt: found.state === 'resolved' ? ago(5 * DAY) : null,
        context: {
            ...(hasTrace
                ? {
                      exceptionClass: 'Symfony\\Component\\Mailer\\Exception\\TransportException',
                      message:
                          'Connection could not be established with host "mail.internal:587": stream_socket_client(): Unable to connect to mail.internal:587 (Connection timed out)',
                      file: 'app/Billing/InvoiceMailer.php',
                      line: 47,
                      trace,
                  }
                : {}),
            facts:
                found.kind === 'failed_job'
                    ? [
                          { label: 'Queue', value: 'mail' },
                          { label: 'Attempts', value: '3 of 3' },
                      ]
                    : [],
        },
        histogram: Array.from({ length: 48 }, (_, index) => ({
            startsAt: ago((47 - index) * HOUR),
            count: id === 101 ? ([46, 88, 131, 74][index - 44] ?? (index === 27 ? 2 : 0)) : index % 7 === 3 ? 2 : 0,
        })),
        children: id === 101 ? affected : [],
        parent: id === 111 || id === 112 ? (problems[0] ?? null) : null,
        activities: [
            {
                id: 4,
                type: 'commented',
                user: peter,
                data: { text: 'The mail host was moved last night. Asking operations for the new address.' },
                createdAt: ago(20 * MINUTE),
            },
            {
                id: 3,
                type: 'notified',
                user: null,
                data: { reason: 'opened', channel: 'On call' },
                createdAt: ago(3.5 * HOUR),
            },
            {
                id: 2,
                type: 'worsened',
                user: null,
                data: { from: 'warning', to: 'critical' },
                createdAt: ago(3.5 * HOUR),
            },
            { id: 1, type: 'opened', user: null, data: { severity: 'warning' }, createdAt: ago(3.6 * HOUR) },
        ],
        can: { act: true, createIssue: found.issue === null, proposeFix: hasTrace },
    };
}

export const projects: Project[] = [
    {
        id: 1,
        slug: 'shop',
        name: 'Shop',
        platform: 'laravel',
        observeOnly: false,
        environments: brokenEnvironments.filter((entry) => entry.projectSlug === 'shop'),
    },
    {
        id: 2,
        slug: 'billing',
        name: 'Billing',
        platform: 'laravel',
        observeOnly: false,
        environments: brokenEnvironments.filter((entry) => entry.projectSlug === 'billing'),
    },
    {
        id: 3,
        slug: 'warehouse',
        name: 'Warehouse',
        platform: 'laravel',
        observeOnly: true,
        environments: brokenEnvironments.filter((entry) => entry.projectSlug === 'warehouse'),
    },
    {
        id: 4,
        slug: 'sms-gateway',
        name: 'SMS gateway',
        platform: 'rust',
        observeOnly: false,
        environments: brokenEnvironments.filter((entry) => entry.projectSlug === 'sms-gateway'),
    },
];

export const defaultLimits = {
    silence_minutes: 3,
    health_warning_minutes: 5,
    health_critical_minutes: 2,
    queue_warning_seconds: 300,
    queue_critical_seconds: 900,
    job_failures_critical_per_hour: 10,
    task_late_minutes: 5,
    task_critical_failures: 3,
    exception_critical_count: 50,
    exception_critical_minutes: 10,
    server_error_warning_percent: 1,
    server_error_warning_count: 10,
    server_error_critical_percent: 5,
    server_error_critical_count: 20,
    slow_route_milliseconds: 2000,
    slow_route_minutes: 15,
    certificate_warning_days: 21,
    certificate_critical_days: 7,
};

export function environment(id: number): EnvironmentDetail | null {
    const found = brokenEnvironments.find((entry) => entry.environmentId === id);

    return found === undefined
        ? null
        : {
              ...found,
              tokenHint: 'x7Qd',
              quietUntil: null,
              limits: { ...defaultLimits, slow_route_milliseconds: 3000 },
              defaultLimits,
              serviceList: id === 1 ? services : services.slice(0, 1).map((service) => ({ ...service, dependsOn: [] })),
          };
}

export function metrics(range: string): MetricSeries {
    const shapes: Record<string, [number, number]> = {
        '1h': [60, 60],
        '24h': [96, 900],
        '7d': [168, 3600],
        '30d': [180, 14_400],
    };
    const [count, seconds] = shapes[range] ?? [96, 900];
    const points = Array.from({ length: count }, (_, index) => {
        const startsAt = new Date(now - (count - 1 - index) * seconds * 1000);
        const hour = startsAt.getHours() + startsAt.getMinutes() / 60;
        const day = 0.07 + Math.exp(-((hour - 11) ** 2) / 14) + 0.75 * Math.exp(-((hour - 15.5) ** 2) / 12);
        const amount = Math.round(seconds * 2.4 * day * (0.88 + 0.24 * Math.abs(Math.sin(index * 1.7))));
        const isTroubled = index > count - (range === '24h' ? 15 : 6);
        const slowness = 150 + 60 * Math.abs(Math.sin(index * 0.8)) + (isTroubled ? 620 : 0);

        return {
            startsAt: startsAt.toISOString(),
            count: amount,
            failures: isTroubled ? Math.round(amount * 0.05) + 3 : index % 17 === 0 ? 1 : 0,
            averageMs: Math.round(slowness * 0.4),
            p95: Math.round(slowness),
        };
    });

    return {
        resolutionSeconds: seconds,
        points,
        totals: {
            count: points.reduce((sum, point) => sum + point.count, 0),
            failures: points.reduce((sum, point) => sum + point.failures, 0),
            averageMs: 96,
            p95: 412,
        },
        releases:
            range === '1h'
                ? []
                : [
                      { version: 'v4.18.1', deployedAt: ago(19 * HOUR) },
                      { version: 'v4.18.2', deployedAt: ago(4.1 * HOUR) },
                  ],
    };
}

export const routes: GroupSummary[] = [
    ['POST /checkout', 4182, 143, 318, 842],
    ['GET /products/{product}', 38_214, 2, 61, 148],
    ['GET /', 21_903, 0, 44, 96],
    ['GET /cart', 9120, 0, 52, 131],
    ['POST /cart/items', 6044, 4, 83, 204],
    ['GET /orders/{order}/invoice', 1210, 0, 410, 1380],
    ['POST /webhooks/payments', 902, 0, 36, 88],
].map(([name, count, failures, averageMs, p95], index) => ({
    groupHash: `route${index}`,
    name: String(name),
    count: Number(count),
    failures: Number(failures),
    averageMs: Number(averageMs),
    p95: Number(p95),
    lastSeenAt: ago(index * MINUTE),
}));
export const jobs: GroupSummary[] = [
    ['App\\Jobs\\SendInvoiceMail', 352, 341, 10_020, 10_240],
    ['App\\Jobs\\SyncStock', 1440, 0, 820, 1900],
    ['App\\Jobs\\ResizeProductImage', 611, 3, 1240, 3100],
    ['App\\Listeners\\UpdateSearchIndex', 5210, 0, 64, 180],
].map(([name, count, failures, averageMs, p95], index) => ({
    groupHash: `job${index}`,
    name: String(name),
    count: Number(count),
    failures: Number(failures),
    averageMs: Number(averageMs),
    p95: Number(p95),
    lastSeenAt: ago(index * MINUTE),
}));

const samples = (shape: (index: number) => number) =>
    Array.from({ length: 48 }, (_, index) => ({
        measuredAt: ago((47 - index) * 5 * MINUTE),
        waiting: Math.round(shape(index)),
    }));
export const queues: Queue[] = [
    {
        id: 1,
        connection: 'redis',
        name: 'mail',
        status: 'critical',
        waiting: 342,
        delayed: 12,
        reserved: 1,
        oldestDueSeconds: 12_960,
        failuresLastHour: 74,
        measuredAt: ago(20_000),
        samples: samples((index) => (index < 6 ? 2 : (index - 5) * 8.1)),
    },
    {
        id: 2,
        connection: 'redis',
        name: 'default',
        status: 'ok',
        waiting: 4,
        delayed: 0,
        reserved: 3,
        oldestDueSeconds: 2,
        failuresLastHour: 0,
        measuredAt: ago(20_000),
        samples: samples((index) => 4 + 5 * Math.abs(Math.sin(index * 0.7))),
    },
    {
        id: 3,
        connection: 'redis',
        name: 'images',
        status: 'ok',
        waiting: 0,
        delayed: 0,
        reserved: 0,
        oldestDueSeconds: 0,
        failuresLastHour: 0,
        measuredAt: ago(20_000),
        samples: samples((index) => (index % 11 < 3 ? 18 : 0)),
    },
];
export const tasks: ScheduledTask[] = [
    {
        id: 1,
        groupHash: 't1',
        name: 'php artisan reminders:send',
        cron: '0 * * * *',
        timezone: 'Europe/Bratislava',
        status: 'warning',
        lastStatus: 'failed',
        lastRunAt: ago(1 * HOUR),
        lastDurationMs: 10_300,
        runningSince: null,
        nextDueAt: new Date(now + 21 * MINUTE).toISOString(),
        consecutiveFailures: 2,
    },
    {
        id: 2,
        groupHash: 't2',
        name: 'php artisan stock:sync',
        cron: '*/5 * * * *',
        timezone: 'UTC',
        status: 'ok',
        lastStatus: 'processed',
        lastRunAt: ago(3 * MINUTE),
        lastDurationMs: 1840,
        runningSince: null,
        nextDueAt: new Date(now + 2 * MINUTE).toISOString(),
        consecutiveFailures: 0,
    },
    {
        id: 3,
        groupHash: 't3',
        name: 'php artisan backup:run --only-db',
        cron: '30 2 * * *',
        timezone: 'Europe/Bratislava',
        status: 'ok',
        lastStatus: 'processed',
        lastRunAt: ago(5 * HOUR),
        lastDurationMs: 94_000,
        runningSince: null,
        nextDueAt: new Date(now + 19 * HOUR).toISOString(),
        consecutiveFailures: 0,
    },
    {
        id: 4,
        groupHash: 't4',
        name: 'php artisan sitemap:generate',
        cron: '0 4 * * 1',
        timezone: 'UTC',
        status: 'unknown',
        lastStatus: null,
        lastRunAt: null,
        lastDurationMs: null,
        runningSince: ago(14 * MINUTE),
        nextDueAt: new Date(now + 4 * DAY).toISOString(),
        consecutiveFailures: 0,
    },
];

const event = (id: number, type: string, name: string, extra: Partial<EventSummary> = {}): EventSummary => ({
    id,
    type,
    name,
    status: null,
    statusCode: null,
    durationMs: null,
    occurredAt: ago(id * 37_000),
    host: 'web-1',
    release: 'v4.18.2',
    traceId: '9f2c51d8a7b04e3e',
    ...extra,
});
export const events: EventSummary[] = [
    event(1, 'job_attempt', 'App\\Jobs\\SendInvoiceMail', { status: 'failed', durationMs: 10_021 }),
    event(2, 'request', 'POST /checkout', { statusCode: 500, durationMs: 903 }),
    event(3, 'request', 'GET /products/{product}', { statusCode: 200, durationMs: 58 }),
    event(4, 'exception', 'TransportException: Connection could not be established with host "mail.internal:587"', {
        status: 'unhandled',
    }),
    event(5, 'scheduled_task', 'php artisan stock:sync', { status: 'processed', durationMs: 1840 }),
    event(6, 'request', 'GET /cart', { statusCode: 200, durationMs: 47 }),
];

export function eventDetail(id: number): EventDetail | null {
    const found = events.find((entry) => entry.id === id);

    return found === undefined
        ? null
        : {
              ...found,
              payload: {
                  message: 'Connection could not be established with host "mail.internal:587"',
                  queue: 'mail',
                  attempt: 3,
                  trace,
                  connection: 'redis',
              },
              related: events.slice(1, 4),
          };
}

const field = (
    name: string,
    type: 'text' | 'secret' | 'url' | 'email_list' | 'number' | 'boolean' | 'project_list' | 'environment_list',
    required = true,
    value?: string | number | boolean,
) => ({
    name,
    type,
    required,
    ...(value === undefined ? {} : { default: value }),
    ...(type === 'url' || /(host|port)$/i.test(name) ? { isAddress: true } : {}),
});
export const modules: Modules = {
    channels: [
        { key: 'mail', fields: [field('addresses', 'email_list')] },
        {
            key: 'nextcloud_talk',
            fields: [field('baseUrl', 'url'), field('roomToken', 'text'), field('botSecret', 'secret')],
        },
        { key: 'webhook', fields: [field('url', 'url'), field('secret', 'secret')] },
    ],
    checks: [
        {
            key: 'http',
            fields: [
                field('url', 'url'),
                field('expectedStatus', 'number', false, 200),
                field('expectedText', 'text', false),
                field('timeoutSeconds', 'number', false, 10),
            ],
        },
        {
            key: 'certificate',
            fields: [
                field('host', 'text'),
                field('port', 'number', false, 443),
                field('timeoutSeconds', 'number', false, 10),
            ],
        },
        { key: 'health', fields: [field('url', 'url'), field('timeoutSeconds', 'number', false, 10)] },
    ],
    issueTrackers: [
        { key: 'gitlab', fields: [field('baseUrl', 'url'), field('project', 'text'), field('token', 'secret')] },
        {
            key: 'github',
            fields: [
                field('baseUrl', 'url', false, 'https://api.github.com'),
                field('repository', 'text'),
                field('token', 'secret'),
            ],
        },
    ],
    exporters: [
        {
            key: 'zabbix',
            fields: [
                field('projectIds', 'project_list', false),
                field('environmentIds', 'environment_list', false),
                field('includeServices', 'boolean', false, true),
                field('includeQueues', 'boolean', false, true),
                field('includeRequests', 'boolean', false, true),
                field('pushHost', 'text', false),
                field('pushPort', 'number', false, 10_051),
                field('pushHostName', 'text', false),
            ],
        },
    ],
};
export const issueConnection: IssueConnection = {
    type: 'gitlab',
    config: { baseUrl: 'https://git.example.com', project: 'billing/api', token: null },
    isEnabled: true,
    lastError: null,
};
export const channels: Channel[] = [
    {
        id: 1,
        type: 'nextcloud_talk',
        name: 'On call',
        config: { baseUrl: 'https://cloud.example.com', roomToken: 'k4ot9mzx', botSecret: null },
        minimumSeverity: 'critical',
        projectIds: null,
        isEscalation: false,
        isEnabled: true,
        lastDeliveredAt: ago(3.5 * HOUR),
        lastError: null,
    },
    {
        id: 2,
        type: 'mail',
        name: 'Developers',
        config: { addresses: ['dev@example.com', 'lead@example.com'] },
        minimumSeverity: 'warning',
        projectIds: [1, 2],
        isEscalation: false,
        isEnabled: true,
        lastDeliveredAt: ago(23 * HOUR),
        lastError: null,
    },
    {
        id: 3,
        type: 'webhook',
        name: 'Pager',
        config: { url: 'https://pager.example.com/hook', secret: null },
        minimumSeverity: 'critical',
        projectIds: null,
        isEscalation: true,
        isEnabled: true,
        lastDeliveredAt: null,
        lastError: 'The receiver answered with status 502.',
    },
];
export const checks: Check[] = [
    {
        id: 1,
        type: 'http',
        name: 'Shop front page',
        config: { url: 'https://shop.example.com', expectedStatus: 200, expectedText: null, timeoutSeconds: 10 },
        serviceId: 11,
        intervalSeconds: 60,
        isEnabled: true,
        lastStatus: 'ok',
        lastSummary: 'Answered 200 in 118 ms.',
        lastRunAt: ago(33_000),
    },
    {
        id: 2,
        type: 'certificate',
        name: 'shop.example.com',
        config: { host: 'shop.example.com', port: 443, timeoutSeconds: 10 },
        serviceId: null,
        intervalSeconds: 3600,
        isEnabled: true,
        lastStatus: 'warning',
        lastSummary: 'Expires in 18 days.',
        lastRunAt: ago(21 * MINUTE),
    },
];
export const exportList: Export[] = [
    {
        id: 1,
        type: 'zabbix',
        name: 'Company Zabbix',
        config: {
            projectIds: null,
            environmentIds: null,
            includeServices: true,
            includeQueues: true,
            includeRequests: true,
            pushHost: null,
            pushPort: 10_051,
            pushHostName: null,
        },
        tokenHint: 'p2Lk',
        isEnabled: true,
        summarizedAt: ago(14_000),
        lastReadAt: ago(38_000),
    },
];
export const members: Member[] = [
    {
        id: 1,
        user: { id: 1, name: 'Jana Demo', email: 'demo@example.com' },
        role: 'owner',
        source: 'local',
        isAdministrator: true,
        isPending: false,
        isBlocked: false,
        projectIds: null,
        hasTwoFactor: true,
        lastSeenAt: ago(20_000),
        invitedAt: null,
        notifications: { isEnabled: true, minimumSeverity: 'warning', projectIds: null },
    },
    {
        id: 2,
        user: { id: 2, name: 'Peter Novák', email: 'peter@example.com' },
        role: 'member',
        source: 'directory',
        isAdministrator: false,
        isPending: false,
        isBlocked: false,
        projectIds: [1],
        hasTwoFactor: true,
        lastSeenAt: ago(26 * 60_000),
        invitedAt: null,
        notifications: { isEnabled: true, minimumSeverity: 'critical', projectIds: [1] },
    },
    {
        id: 3,
        user: { id: 3, name: 'Eva Horváthová', email: 'eva@example.com' },
        role: 'viewer',
        source: 'local',
        isAdministrator: false,
        isPending: true,
        isBlocked: false,
        projectIds: null,
        hasTwoFactor: false,
        lastSeenAt: null,
        invitedAt: ago(2 * DAY),
        notifications: { isEnabled: false, minimumSeverity: 'critical', projectIds: null },
    },
    {
        id: 4,
        user: { id: 4, name: 'Martin Kováč', email: 'martin@example.com' },
        role: 'member',
        source: 'directory',
        isAdministrator: false,
        isPending: false,
        isBlocked: false,
        projectIds: null,
        hasTwoFactor: false,
        lastSeenAt: ago(3 * HOUR),
        invitedAt: null,
        notifications: { isEnabled: false, minimumSeverity: 'critical', projectIds: null },
    },
    {
        id: 5,
        user: { id: 5, name: 'Lucia Bieliková', email: 'lucia@example.com' },
        role: 'viewer',
        source: 'sso',
        isAdministrator: false,
        isPending: false,
        isBlocked: false,
        projectIds: [1, 2],
        hasTwoFactor: false,
        lastSeenAt: ago(6 * DAY),
        invitedAt: null,
        notifications: { isEnabled: true, minimumSeverity: 'critical', projectIds: [2] },
    },
    {
        id: 6,
        user: { id: 6, name: 'Tomáš Urban', email: 'tomas@example.com' },
        role: 'member',
        source: 'directory',
        isAdministrator: false,
        isPending: false,
        isBlocked: true,
        projectIds: null,
        hasTwoFactor: false,
        lastSeenAt: ago(48 * DAY),
        invitedAt: null,
        notifications: { isEnabled: false, minimumSeverity: 'critical', projectIds: null },
    },
    {
        id: 7,
        user: { id: 7, name: 'Nina Šimková', email: 'nina@example.com' },
        role: 'member',
        source: 'local',
        isAdministrator: false,
        isPending: false,
        isBlocked: false,
        projectIds: [],
        hasTwoFactor: false,
        lastSeenAt: ago(9 * DAY),
        invitedAt: null,
        notifications: { isEnabled: false, minimumSeverity: 'critical', projectIds: null },
    },
];
export const session: Session = {
    product: { name: 'Monitor', slug: 'monitor' },
    user: {
        id: 1,
        name: 'Jana Demo',
        email: 'demo@example.com',
        isEmailConfirmed: true,
        pendingEmail: null,
        locale: 'en',
        twoFactorEnabled: false,
        isAdministrator: true,
        source: 'local',
        mustEnableTwoFactor: false,
    },
    workspaces: [
        { id: 1, slug: 'acme', name: 'Acme', role: 'owner' },
        { id: 2, slug: 'side-project', name: 'Side project', role: 'member' },
    ],
    oidc: { enabled: true, label: 'Company account', passwordUrl: null },
    signIn: {
        password: true,
        directory: { enabled: true, label: 'Acme', passwordUrl: 'https://password.example.com' },
        usesUsername: true,
    },
    mailEnabled: true,
    setupRequired: false,
    isSetupOpen: false,
    repository: 'example/monitor',
};

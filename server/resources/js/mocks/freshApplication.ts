import type { EnvironmentSummary, Project } from '@/api/types';
import { projects as examples } from './fixtures';

const FIRST_RECORD_MS = 8000;
let project: Project | null = null;
let connectedAt = 0;

function environment(name: string): EnvironmentSummary {
    const example = examples[0]?.environments[0] as EnvironmentSummary;

    return { ...example, environmentId: 1, environmentName: name, lastEventAt: null, status: 'unknown', services: [] };
}

/** The first application of a new server. Its first record arrives a moment after the token was made. */
export const freshApplication = {
    owns: (path: string): boolean => /^\/projects(\/[^/]+\/environments)?$|\/token$/.test(path),
    projects(): Project[] {
        if (project === null) {
            return [];
        }

        const hasRecord = connectedAt > 0 && Date.now() - connectedAt > FIRST_RECORD_MS;
        const lastEventAt = hasRecord ? new Date().toISOString() : null;

        return [{ ...project, environments: project.environments.map((entry) => ({ ...entry, lastEventAt })) }];
    },
    write(path: string, body: unknown, token: string): object {
        const input = body as { name?: string; platform?: string };

        if (path === '/projects') {
            project = {
                id: 1,
                slug: 'shop',
                name: input.name ?? '',
                platform: input.platform ?? 'laravel',
                observeOnly: true,
                environments: [],
            };

            return project;
        }

        connectedAt = Date.now();

        if (project !== null && path.endsWith('/environments')) {
            const created = { ...environment(input.name ?? ''), projectName: project.name };
            project = { ...project, environments: [created] };

            return { ...created, token };
        }

        return { token };
    },
};

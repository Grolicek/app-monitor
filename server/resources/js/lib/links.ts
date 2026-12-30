import type { Query } from '@/api/client';

const PROOF_NAMES = ['address', 'expires', 'mailed', 'signature'];

/** The values that prove a mailed link, in the order the server signed them. */
export function proofOf(query: Record<string, unknown>): Query {
    return Object.fromEntries(
        PROOF_NAMES.filter((name) => typeof query[name] === 'string').map((name) => [name, String(query[name])]),
    );
}

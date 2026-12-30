import type { SetupSuggestions, SystemSection } from '@/api/types';
import { draftValue, fieldsOf, type SystemDraft, type SystemSectionKey } from './systemSections';

export interface FoundValue {
    draft: SystemDraft[string];
    /** The key of the text that names the place. */
    place: string;
}

/**
 * What can be filled in before anybody saved this section. A value that the server was started with wins over a found
 * one, because somebody chose it.
 */
export function foundValues(
    section: SystemSectionKey,
    saved: SystemSection,
    suggestions: SetupSuggestions | undefined,
): Record<string, FoundValue> {
    if (saved.updatedAt !== null) {
        return {};
    }

    const found: Record<string, FoundValue> = {};

    for (const field of fieldsOf(section)) {
        const suggestion = suggestions?.[section]?.[field.name];

        if (field.type === 'secret') {
            continue;
        }

        if (saved.origins[field.name] === 'server') {
            found[field.name] = { draft: draftValue(field, saved.values[field.name]), place: 'server' };
        } else if (suggestion !== undefined) {
            found[field.name] = { draft: draftValue(field, suggestion.value), place: suggestion.from };
        }
    }

    return found;
}

/** Fills the fields that still hold what they started with. */
export function withFound(draft: SystemDraft, start: SystemDraft, found: Record<string, FoundValue>): SystemDraft {
    const filled = { ...draft };

    for (const [name, value] of Object.entries(found)) {
        if (isSame(draft[name], start[name])) {
            filled[name] = value.draft;
        }
    }

    return filled;
}

export function isSame(one: unknown, other: unknown): boolean {
    return JSON.stringify(one) === JSON.stringify(other);
}

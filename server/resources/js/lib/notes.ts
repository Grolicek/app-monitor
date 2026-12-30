export type NoteBlock = { kind: 'title' | 'text'; text: string } | { kind: 'list'; items: string[] };

/** Release notes come from outside, so only titles, lists and plain text are read and nothing becomes markup. */
export function readNotes(notes: string): NoteBlock[] {
    const blocks: NoteBlock[] = [];

    for (const line of notes.split(/\r?\n/).map((entry) => entry.trim())) {
        const last = blocks.at(-1);
        const item = /^[-*]\s+(.*)$/.exec(line)?.[1];
        const title = /^#{1,6}\s+(.*)$/.exec(line)?.[1];

        if (line === '') {
            continue;
        }

        if (item === undefined) {
            blocks.push({ kind: title === undefined ? 'text' : 'title', text: title ?? line });
        } else if (last?.kind === 'list') {
            last.items.push(item);
        } else {
            blocks.push({ kind: 'list', items: [item] });
        }
    }

    return blocks;
}

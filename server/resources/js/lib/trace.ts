import type { TraceFrame } from '@/api/types';

export interface CodeLine {
    number: number;
    text: string;
    isFailing: boolean;
}

export interface ApplicationPart {
    kind: 'application';
    index: number;
    frame: TraceFrame;
}

export interface LibraryPart {
    kind: 'library';
    index: number;
    frames: TraceFrame[];
}

export type TracePart = ApplicationPart | LibraryPart;

export function foldTrace(trace: TraceFrame[]): TracePart[] {
    const parts: TracePart[] = [];

    trace.forEach((frame, index) => {
        const previous = parts.at(-1);

        if (frame.isApplication) {
            parts.push({ kind: 'application', index, frame });
        } else if (previous?.kind === 'library') {
            previous.frames.push(frame);
        } else {
            parts.push({ kind: 'library', index, frames: [frame] });
        }
    });

    return parts;
}

export function lineOf(file: string): number | null {
    const match = /:(\d+)$/.exec(file);

    return match?.[1] === undefined ? null : Number(match[1]);
}

export function codeLines(frame: TraceFrame): CodeLine[] {
    if (frame.code === null) {
        return [];
    }

    const failing = lineOf(frame.file);
    const entries = Object.entries(frame.code)
        .map(([number, text]) => ({ number: Number(number), text, isFailing: Number(number) === failing }))
        .sort((left, right) => left.number - right.number);
    const indents = entries
        .filter((line) => line.text.trim() !== '')
        .map((line) => /^\s*/.exec(line.text)?.[0].length ?? 0);
    const shared = indents.length === 0 ? 0 : Math.min(...indents);

    return entries.map((line) => ({ ...line, text: line.text.slice(shared) }));
}

export function traceAsText(title: string, trace: TraceFrame[]): string {
    const frames = trace.map((frame, index) => `#${index} ${frame.file} ${frame.source}`.trimEnd());

    return [title, ...frames].join('\n');
}

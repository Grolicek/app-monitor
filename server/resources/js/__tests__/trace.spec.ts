import { describe, expect, it } from 'vitest';
import type { TraceFrame } from '@/api/types';
import TraceView from '@/components/problems/TraceView.vue';
import { codeLines, foldTrace, lineOf } from '@/lib/trace';
import { mountAt } from './setup';

const library = (file: string): TraceFrame => ({ file, source: 'vendor()', code: null, isApplication: false });
const own: TraceFrame = {
    file: 'app/Order.php:12',
    source: 'Order->total()',
    isApplication: true,
    code: { '13': '    }', '11': '    {', '12': '        <b>danger</b>' },
};
const trace = [library('vendor/a.php:1'), library('vendor/b.php:2'), own, library('vendor/c.php:3')];

describe('foldTrace', () => {
    it('folds neighbouring library frames and keeps the order', () => {
        const parts = foldTrace(trace);

        expect(parts.map((part) => part.kind)).toEqual(['library', 'application', 'library']);
        expect(parts[0]?.kind === 'library' && parts[0].frames).toHaveLength(2);
    });

    it('sorts code by line, removes shared indentation and marks the failing line', () => {
        const lines = codeLines(own);

        expect(lines.map((line) => line.number)).toEqual([11, 12, 13]);
        expect(lines[0]?.text).toBe('{');
        expect(lines.filter((line) => line.isFailing).map((line) => line.number)).toEqual([12]);
    });

    it('reads the line from the end of the file name', () => {
        expect(lineOf('C:/app/Order.php:9')).toBe(9);
        expect(lineOf('main')).toBeNull();
    });
});

describe('TraceView', () => {
    it('hides library frames until they are asked for and never renders markup from code', async () => {
        const { wrapper } = await mountAt(TraceView, { props: { trace, heading: 'Failure' } });

        expect(wrapper.text()).not.toContain('vendor/a.php');
        expect(wrapper.find('b').exists()).toBe(false);
        expect(wrapper.text()).toContain('<b>danger</b>');

        const toggle = wrapper.get('button[aria-expanded="false"]');
        await toggle.trigger('click');

        expect(wrapper.text()).toContain('vendor/a.php:1');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        wrapper.unmount();
    });
});

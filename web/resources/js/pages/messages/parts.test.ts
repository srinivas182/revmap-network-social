import { expect, it } from 'vitest';
import { asWords, filled, moved } from './parts';

it('puts a part where it was dropped', () => {
    expect(moved(['a', 'b', 'c'], 0, 3)).toEqual(['b', 'c', 'a']);
    expect(moved(['a', 'b', 'c'], 2, 0)).toEqual(['c', 'a', 'b']);
    expect(moved(['a', 'b', 'c'], 1, 1)).toEqual(['a', 'b', 'c']);
    expect(moved(['a', 'b', 'c'], 1, 2)).toEqual(['a', 'b', 'c']);
});

it('fills in a name and makes one text of the parts', () => {
    expect(filled('Hi {first}, {title}', { subject: 's', title: 'your bill', first: 'Sam', lines: [], code: null, button: null, note: null, items: [] })).toBe('Hi Sam, your bill');
    expect(asWords([{ type: 'heading', text: 'News' }, { type: 'list', text: 'a\nb' }, { type: 'line' }, { type: 'button', label: 'Go', link: '/x' }])).toBe('# News\n- a\n- b\n[button] Go | /x');
});

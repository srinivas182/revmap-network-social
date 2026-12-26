import { expect, it } from 'vitest';
import { clockWords, sentence, type Trigger } from './parts';

const lead: Trigger = { id: 'lead.new', group: 'x', label: 'A new lead comes in', forTeam: true, canAnswer: true, isClock: false, isNews: true, canLetter: false };

it('says a workflow in one sentence', () => {
    expect(sentence({ name: 'x', trigger: 'lead.new', is_team: false, checks: [{ what: 'hours', is: 'out', from: '08:00', to: '18:30' }], steps: [{ type: 'answer', words: 'Hi' }, { type: 'wait', n: 1, unit: 'hours' }, { type: 'check', is: 'unread' }, { type: 'task', to: 'me', words: 'x', days: 1, urgent: true }], clock: null }, lead, {}))
        .toBe('When a new lead comes in, and it is not between 8 am and 6:30 pm: answer the person who asked, then wait 1 hour, then go on only if nobody looked at it, then give you an urgent task for tomorrow.');
    expect(sentence({ name: 'x', trigger: 'time.week', is_team: false, checks: [], steps: [{ type: 'tell', to: '7', words: 'x' }], clock: { at: '12:00', days: [1, 3, 5] } }, { ...lead, id: 'time.week', isClock: true }, { 7: 'Mia' })).toBe('Each Monday, Wednesday and Friday at 12 pm: tell Mia.');
    expect(clockWords('00:05')).toBe('12:05 am');
});

import { BellRing, CalendarDays, CheckCheck, ClipboardList, Clock3, Eye, Gift, House, Inbox, Mail, Megaphone, PeopleFull, Send, ShieldAlert, TriangleAlert, Trophy, type LucideIcon } from '@/ui/icons';

export type Check = { what: 'words'; is: 'has' | 'not'; value: string } | { what: 'hours'; is: 'in' | 'out'; from: string; to: string } | { what: 'days'; is: 'week' | 'weekend' };
export type Unit = 'minutes' | 'hours' | 'days' | 'morning';
export type Step = { type: 'wait'; n: number; unit: Unit } | { type: 'check'; is: 'unread' | 'seen' } | { type: 'tell'; to: string; words: string } | { type: 'task'; to: string; words: string; days: number; urgent: boolean } | { type: 'answer'; words: string } | { type: 'letter'; key: string };
export type StepType = Step['type'];
export type Clock = { at: string; days?: number[]; day?: number };
export type Trigger = { id: string; group: string; label: string; forTeam: boolean; canAnswer: boolean; isClock: boolean; isNews: boolean; canLetter: boolean };
export type Plan = { name: string; trigger: string; is_team: boolean; checks: Check[]; steps: Step[]; clock: Clock | null };
export type Flow = { id: number; name: string; trigger: string; when: string; is_team: boolean; on: boolean; whyOff: string | null; does: StepType[] };
export type RunLine = { id: number; name: string; title: string; link: string; status: 'ready' | 'waiting' | 'done' | 'stopped' | 'failed'; due: string | null; at: string; log: { at: string; words: string; ok: boolean }[] };

/** Each step has its own colour, so a long workflow reads at a glance. */
export const looks: Record<StepType, { label: string; about: string; icon: LucideIcon; colour: string; start: Step }> = {
    tell: { label: 'Tell someone', about: 'Under the bell, and by email or phone as they chose', icon: BellRing, colour: 'bg-[#e6f0ff] text-[#0b5fe0]', start: { type: 'tell', to: 'me', words: '{news}' } },
    task: { label: 'Make a task', about: 'For you or a colleague, with a day', icon: ClipboardList, colour: 'bg-[#e3f5ec] text-[#12805c]', start: { type: 'task', to: 'me', words: '{news}', days: 0, urgent: false } },
    answer: { label: 'Send an answer', about: 'To the person who asked, in your name', icon: Send, colour: 'bg-[#fdeaec] text-[#c4283a]', start: { type: 'answer', words: 'Hi {first}, thank you for asking about {home}. ' } },
    letter: { label: 'Send an email of HQ', about: 'One that you wrote under Emails', icon: Mail, colour: 'bg-[#e2f4fd] text-[#0277a8]', start: { type: 'letter', key: '' } },
    wait: { label: 'Wait', about: 'Minutes, hours, days or until the morning', icon: Clock3, colour: 'bg-[#fff3dc] text-[#a86400]', start: { type: 'wait', n: 1, unit: 'hours' } },
    check: { label: 'Go on only if', about: 'Nobody looked yet, or someone did', icon: Eye, colour: 'bg-[#efe9fb] text-[#6b3fb5]', start: { type: 'check', is: 'unread' } },
};
export const groupSigns: Record<string, LucideIcon> = { 'Leads and messages': Inbox, Visits: CalendarDays, 'Selling and offers': Trophy, Homes: House, Renting: House, 'Tasks and team': ClipboardList, Money: Gift, Community: PeopleFull, 'My work at SRE': ShieldAlert, 'On the platform': Megaphone, 'By the clock': Clock3 };
export const readySigns: Record<string, LucideIcon> = { send: Send, bell: BellRing, team: PeopleFull, home: House, clock: Clock3 };
export const states: Record<RunLine['status'], ['good' | 'warn' | 'bad' | 'plain' | 'info', string, LucideIcon]> = { ready: ['info', 'Starts now', Clock3], waiting: ['info', 'Waits', Clock3], done: ['good', 'Done', CheckCheck], stopped: ['plain', 'Not needed', CheckCheck], failed: ['bad', 'Did not work', TriangleAlert] };

const week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
export const dayNames = week;
/** 14:30 as people say it. */
export const clockWords = (at: string) => { const [hour = 0, minute = 0] = at.split(':').map(Number); return `${hour % 12 || 12}${minute ? `:${String(minute).padStart(2, '0')}` : ''} ${hour < 12 ? 'am' : 'pm'}`; };
const list = (words: string[]) => (words.length < 2 ? (words[0] ?? '') : `${words.slice(0, -1).join(', ')} and ${words.at(-1)}`);

export function checkWords(one: Check): string {
    if (one.what === 'words') return one.is === 'has' ? `it says “${one.value}”` : `it does not say “${one.value}”`;
    if (one.what === 'days') return one.is === 'week' ? 'it is Monday to Friday' : 'it is the weekend';
    return `it is ${one.is === 'in' ? 'between' : 'not between'} ${clockWords(one.from)} and ${clockWords(one.to)}`;
}

export function stepWords(one: Step, people: Record<string, string>, letters: Record<string, string> = {}): string {
    const who = (to: string) => (to === 'me' ? 'you' : to === 'them' ? 'the person it happened to' : (people[to] ?? 'someone'));
    switch (one.type) {
        case 'wait': return one.unit === 'morning' ? 'wait until 8 in the morning' : `wait ${one.n} ${one.n === 1 ? one.unit.slice(0, -1) : one.unit}`;
        case 'check': return one.is === 'unread' ? 'go on only if nobody looked at it' : 'go on only if someone looked at it';
        case 'tell': return `tell ${who(one.to)}`;
        case 'task': return `give ${who(one.to)} ${one.urgent ? 'an urgent task' : 'a task'}${one.days === 0 ? ' for today' : one.days === 1 ? ' for tomorrow' : `, ${one.days} days later`}`;
        case 'answer': return 'answer the person who asked';
        case 'letter': return `send the email ${letters[one.key] ?? ''}`.trim();
    }
}

/** The whole workflow as one sentence, so anyone can check it. */
export function sentence(plan: Plan, trigger: Trigger | undefined, people: Record<string, string>, letters: Record<string, string> = {}): string {
    if (!trigger) return 'Choose what starts it.';
    const when = trigger.isClock && plan.clock ? (trigger.id === 'time.month' ? `On day ${plan.clock.day ?? 1} of each month at ${clockWords(plan.clock.at)}` : `Each ${list((plan.clock.days ?? []).map((day) => week[day - 1] ?? ''))} at ${clockWords(plan.clock.at)}`) : `When ${trigger.label.charAt(0).toLowerCase()}${trigger.label.slice(1)}${plan.is_team ? ', for anyone in your team' : ''}`;
    const only = plan.checks.length > 0 ? `, and ${list(plan.checks.map(checkWords))}` : '';
    const steps = plan.steps.map((one) => stepWords(one, people, letters));
    return steps.length === 0 ? `${when}${only}.` : `${when}${only}: ${steps.join(', then ')}.`;
}

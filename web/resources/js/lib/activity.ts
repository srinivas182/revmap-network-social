const words: Record<string, (subject: string) => string> = {
    'staff.signed-in': () => 'Signed in',
    'staff.added': () => 'Added a staff account',
    'switch.changed': (subject) => `Changed who sees ${tidy(subject)}`,
    'setting.changed': (subject) => `Changed the setting ${tidy(subject)}`,
    'integration.saved': (subject) => `Saved details for ${tidy(subject)}`,
    'integration.tested': (subject) => `Tested ${tidy(subject)}`,
    'integration.switched': (subject) => `Switched ${tidy(subject)}`,
    'backup.started': () => 'Started a backup',
};

const tidy = (subject: string) => subject.replace(/^module\./, '').replace(/[._-]/g, ' ');

/** Turns a stored action name into words. A new action still reads well. */
export const describeAction = (action: string, subject: string) =>
    words[action]?.(subject) ?? `${tidy(action)}: ${tidy(subject)}`.replace(/^./, (letter) => letter.toUpperCase());

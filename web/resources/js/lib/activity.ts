const words: Record<string, (subject: string) => string> = {
    'person.signed-in': () => 'Signed in',
    'person.joined': () => 'Joined',
    'person.passkey-added': () => 'Added face or fingerprint',
    'person.passkey-removed': () => 'Removed face or fingerprint',
    'person.password-changed': () => 'Changed the password',
    'person.phone-verified': () => 'Added a mobile',
    'person.two-step-changed': () => 'Changed the second step',
    'person.admin-pause': () => 'Paused the account',
    'person.admin-open': () => 'Opened the account',
    'person.admin-reset': () => 'Reset the sign-in',
    'person.admin-sign-out': () => 'Signed out every device',
    'role.added': () => 'Added a role',
    'role.changed': () => 'Changed a role',
    'check.approved': () => 'Approved a role',
    'check.refused': () => 'Refused a role',
    'check.more': () => 'Asked for more details',
    'team.invited': () => 'Invited someone to the team',
    'team.joined': () => 'Joined a team',
    'team.permissions': () => 'Changed what someone can do',
    'document.opened': () => 'Opened a private file',
    'device.ended': () => 'Signed out a device',
    'device.all-ended': () => 'Signed out devices',
    'staff.removed': () => 'Removed a staff account',
    'staff.areas-changed': () => 'Changed Admin access',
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

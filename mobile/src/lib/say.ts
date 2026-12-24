/** The name of this phone, so its owner knows it on the Security page. Signs the server refuses are left out. */
export const phoneName = (name: string | null) => (name ?? 'a phone').replace(/[^\p{L}\p{N} .,()_'-]/gu, '').trim().slice(0, 60) || 'a phone';

/** Tomorrow and the days after, at ten in the morning, in the form the server reads. */
export const soon = (days: number, now = new Date()): string => { const at = new Date(now); at.setDate(at.getDate() + days); const two = (one: number) => String(one).padStart(2, '0'); return `${at.getFullYear()}-${two(at.getMonth() + 1)}-${two(at.getDate())}T10:00`; };

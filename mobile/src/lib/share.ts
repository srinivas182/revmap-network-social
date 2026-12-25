import { Platform, Share } from 'react-native';
import { call } from './api';
import type { Made } from './types';

/** Shares a page of ours with the member's own link. Whoever may earn says so in the first line. */
export async function sharePage(path: string, title: string, otherwise: string) {
    const made = await call<Made>('/shares', { method: 'POST', body: { path, title } }).catch(() => null);
    const link = made?.link ?? otherwise;
    const words = [made?.ad, title].filter(Boolean).join('\n');
    await Share.share(Platform.OS === 'ios' ? { url: link, message: words } : { message: `${words}\n${link}` });
}

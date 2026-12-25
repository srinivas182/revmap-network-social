import { File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import { Linking, Platform, Share } from 'react-native';
import { call } from './api';
import type { Made } from './types';

/** Shares a page of ours with the member's own link. Whoever may earn says so in the first line. */
export async function sharePage(path: string, title: string, otherwise: string) {
    const made = await call<Made>('/shares', { method: 'POST', body: { path, title } }).catch(() => null);
    const link = made?.link ?? otherwise;
    const words = [made?.ad, title].filter(Boolean).join('\n');
    await Share.share(Platform.OS === 'ios' ? { url: link, message: words } : { message: `${words}\n${link}` });
}

/** Brings a picture or a film to the phone, and opens the share sheet. From there it can be saved or posted. */
export async function shareFile(link: string, name: string, mime: string) {
    if (Platform.OS === 'web' || !(await Sharing.isAvailableAsync())) { await Linking.openURL(link); return; }
    const place = new File(Paths.cache, name);
    if (place.exists) place.delete();
    const file = await File.downloadFileAsync(link, place).catch(() => { throw new Error('That did not arrive. Check your internet and try again.'); });
    await Sharing.shareAsync(file.uri, { mimeType: mime });
}

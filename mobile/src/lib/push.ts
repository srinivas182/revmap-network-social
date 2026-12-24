import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { Platform } from 'react-native';
import { call } from './api';

if (Platform.OS !== 'web') {
    Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: true }) });
}

export type PushState = 'on' | 'ask' | 'refused' | 'none';

export async function pushState(): Promise<PushState> {
    if (Platform.OS === 'web' || !Device.isDevice) return 'none';
    const now = await Notifications.getPermissionsAsync();
    return now.granted ? 'on' : now.canAskAgain ? 'ask' : 'refused';
}

/** The phone asks only after a person pressed a button that says what for. After that, each start sends the newest line. */
export async function turnOnPush(mayAsk: boolean): Promise<PushState> {
    if (Platform.OS === 'web' || !Device.isDevice) return 'none';
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('alerts', { name: 'Messages, visits and leads', importance: Notifications.AndroidImportance.HIGH });
    let now = await Notifications.getPermissionsAsync();
    if (!now.granted && mayAsk && now.canAskAgain) now = await Notifications.requestPermissionsAsync();
    if (!now.granted) return now.canAskAgain ? 'ask' : 'refused';
    const projectId = (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId;
    if (!projectId) return 'none';
    const { data } = await Notifications.getExpoPushTokenAsync({ projectId });
    await call('/push', { method: 'PUT', body: { token: data } });
    return 'on';
}

export async function forgetPush(): Promise<void> {
    if (Platform.OS === 'web') return;
    await Promise.allSettled([call('/push', { method: 'DELETE' }), Notifications.setBadgeCountAsync(0), Notifications.dismissAllNotificationsAsync()]);
}

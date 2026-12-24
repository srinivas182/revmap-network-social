import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

/** The token lives in the safe of the phone. The web build is only for looking at screens. */
const safe = Platform.OS !== 'web';
const options: SecureStore.SecureStoreOptions = { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY };

export const read = async (key: string): Promise<string | null> => (safe ? SecureStore.getItemAsync(key).catch(() => null) : localStorage.getItem(key));
export const write = async (key: string, value: string): Promise<void> => (safe ? SecureStore.setItemAsync(key, value, options) : localStorage.setItem(key, value));
export const drop = async (key: string): Promise<void> => (safe ? SecureStore.deleteItemAsync(key).catch(() => undefined) : localStorage.removeItem(key));

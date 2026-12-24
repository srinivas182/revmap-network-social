import { existsSync } from 'node:fs';
import type { ExpoConfig } from 'expo/config';

// The address of the website. Another one is only for tests.
const site = process.env.SRE_SITE ?? 'https://socialrealestate.ai';
const host = new URL(site).host;
// Silka is licensed, so its files are added on the computer that builds the app. Without them the phone's own font is used.
const fonts = ['Regular', 'Medium', 'SemiBold', 'Bold'].map((one) => `./assets/fonts/Silka-${one}.ttf`);
const hasSilka = fonts.every((one) => existsSync(one));

const config: ExpoConfig = {
    name: 'Social Real Estate',
    slug: 'social-real-estate',
    version: '1.0.0',
    scheme: 'sre',
    orientation: 'default',
    userInterfaceStyle: 'light',
    icon: './assets/icon.png',
    ios: {
        bundleIdentifier: 'ai.socialrealestate.app',
        supportsTablet: true,
        associatedDomains: [`applinks:${host}`],
        config: { usesNonExemptEncryption: false },
        infoPlist: { NSFaceIDUsageDescription: 'Open the app with your face.' },
        privacyManifests: {
            NSPrivacyTracking: false,
            NSPrivacyCollectedDataTypes: ['Name', 'EmailAddress', 'PhoneNumber', 'SearchHistory', 'PhotosorVideos', 'OtherUserContent'].map((type) => ({ NSPrivacyCollectedDataType: `NSPrivacyCollectedDataType${type}`, NSPrivacyCollectedDataTypeLinked: true, NSPrivacyCollectedDataTypeTracking: false, NSPrivacyCollectedDataTypePurposes: ['NSPrivacyCollectedDataTypePurposeAppFunctionality'] })),
        },
    },
    android: {
        package: 'ai.socialrealestate.app',
        adaptiveIcon: { backgroundColor: '#ffffff', foregroundImage: './assets/android-front.png', monochromeImage: './assets/android-one-colour.png' },
        intentFilters: [{ action: 'VIEW', autoVerify: true, category: ['BROWSABLE', 'DEFAULT'], data: ['/property', '/messages', '/visit', '/in/', '/leads', '/alerts'].map((pathPrefix) => ({ scheme: 'https', host, pathPrefix })) }],
        permissions: ['CAMERA', 'POST_NOTIFICATIONS', 'USE_BIOMETRIC'],
        blockedPermissions: ['android.permission.RECORD_AUDIO', 'android.permission.READ_EXTERNAL_STORAGE', 'android.permission.WRITE_EXTERNAL_STORAGE', 'android.permission.SYSTEM_ALERT_WINDOW', 'android.permission.READ_CALENDAR', 'android.permission.WRITE_CALENDAR'],
        allowBackup: false,
    },
    web: { output: 'single', favicon: './assets/favicon.png' },
    plugins: [
        'expo-router', 'expo-secure-store', 'expo-image', 'expo-web-browser', '@maplibre/maplibre-react-native',
        ['expo-splash-screen', { backgroundColor: '#ffffff', image: './assets/splash.png', imageWidth: 140 }],
        ['expo-status-bar', { style: 'dark' }],
        ['expo-camera', { cameraPermission: 'Scan the code at the door of an open home, or take a photo for a message.', microphonePermission: false, recordAudioAndroid: false }],
        ['expo-image-picker', { photosPermission: 'Send a photo in a message.', cameraPermission: 'Take a photo for a message.', microphonePermission: false }],
        ['expo-local-authentication', { faceIDPermission: 'Open the app with your face.' }],
        ['expo-notifications', { icon: './assets/alert.png', color: '#0b6cf0', defaultChannel: 'alerts' }],
        // Only a build for tests may talk to a computer without https.
        ['expo-build-properties', { android: { usesCleartextTraffic: site.startsWith('http://') } }],
        ['expo-font', hasSilka ? { fonts } : {}],
    ],
    extra: { site, hasSilka, eas: { projectId: process.env.EAS_PROJECT_ID } },
    experiments: { typedRoutes: false, reactCompiler: true },
};

export default config;

import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { useRouter } from 'expo-router';
import { QrCode } from 'lucide-react-native';
import { useRef, useState } from 'react';
import { Linking, Platform, View } from 'react-native';
import { color } from '@/brand';
import { doorCode } from '@/lib/links';
import { Empty, Loading, Notice } from '@/ui/parts';
import { Text } from '@/ui/text';

/** Reads the code on the agent's screen. A code that is not ours does nothing. */
export default function Scan() {
    const router = useRouter();
    const [may, ask] = useCameraPermissions();
    const [wrong, setWrong] = useState(false);
    const done = useRef(false);
    if (!may) return <Loading />;
    if (!may.granted) return <Empty icon={QrCode} title="Scan the code at the door" text="The agent shows a code on a phone or on paper. We use the camera only to read it." action={may.canAskAgain ? { label: 'Use the camera', onPress: () => void ask() } : { label: 'Open settings', onPress: () => void Linking.openSettings() }} />;
    return (
        <View style={{ flex: 1, backgroundColor: '#000000' }}>
            <CameraView style={{ flex: 1 }} facing="back" barcodeScannerSettings={{ barcodeTypes: ['qr'] }} onBarcodeScanned={({ data }) => {
                if (done.current) return;
                const code = doorCode(data);
                if (!code) { setWrong(true); return; }
                done.current = true;
                if (Platform.OS !== 'web') void Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
                router.replace(`/in/${code}`);
            }} />
            <View pointerEvents="none" style={{ position: 'absolute', top: 0, bottom: 0, left: 0, right: 0, alignItems: 'center', justifyContent: 'center' }}><View style={{ width: 240, height: 240, borderRadius: 24, borderWidth: 4, borderColor: '#ffffff' }} /></View>
            <View style={{ padding: 20, paddingBottom: 40, backgroundColor: color.ink }}>{wrong ? <Notice tone="warn">That is another kind of code. Ask the agent for the check-in code.</Notice> : <Text tone="white" style={{ textAlign: 'center' }}>Hold the code inside the square.</Text>}</View>
        </View>
    );
}

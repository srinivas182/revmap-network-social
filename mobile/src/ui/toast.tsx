import { createContext, use, useEffect, useState, type ReactNode } from 'react';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color, radius } from '@/brand';
import { Text } from './text';

const Context = createContext<(words: string | null | undefined) => void>(() => undefined);
export const useToast = () => use(Context);

export function ToastProvider({ children }: { children: ReactNode }) {
    const [words, setWords] = useState<{ text: string; at: number } | null>(null);
    const space = useSafeAreaInsets();
    useEffect(() => {
        if (!words) return;
        const timer = setTimeout(() => setWords(null), 5000);
        return () => clearTimeout(timer);
    }, [words]);
    return (
        <Context value={(text) => { if (text) setWords({ text, at: Date.now() }); }}>
            {children}
            {words && <View pointerEvents="none" accessibilityLiveRegion="polite" style={{ position: 'absolute', left: 16, right: 16, bottom: space.bottom + 78, alignItems: 'center' }}><View style={{ backgroundColor: color.ink, borderRadius: radius.control, paddingHorizontal: 18, paddingVertical: 13 }}><Text weight={500} tone="white">{words.text}</Text></View></View>}
        </Context>
    );
}

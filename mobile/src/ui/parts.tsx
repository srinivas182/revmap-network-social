import { Image } from 'expo-image';
import { useRouter, type Href } from 'expo-router';
import { X, type LucideIcon } from 'lucide-react-native';
import { useState, type ReactNode } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, TextInput, View, type StyleProp, type TextInputProps, type ViewStyle } from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { color, radius } from '@/brand';
import type { Tone } from '@/lib/types';
import { face, Text } from './text';

export const soft: Record<Tone, [string, string]> = { good: [color.goodSoft, color.good], warn: [color.warnSoft, color.warn], bad: [color.badSoft, color.bad], plain: [color.canvas, color.inkSoft], info: [color.actionSoft, color.actionDark] };

type Look = 'action' | 'line' | 'search' | 'danger';
const looks: Record<Look, { box: ViewStyle; ink: string }> = {
    action: { box: { backgroundColor: color.action }, ink: '#ffffff' }, line: { box: { backgroundColor: color.surface, borderWidth: 1, borderColor: color.lineStrong }, ink: color.ink },
    search: { box: { backgroundColor: color.search, borderRadius: radius.pill }, ink: '#ffffff' }, danger: { box: { backgroundColor: color.bad }, ink: '#ffffff' },
};

export function Button({ label, onPress, look = 'action', icon: Icon, busy = false, disabled = false, style, says }: { label: string; onPress: () => void; look?: Look; icon?: LucideIcon; busy?: boolean; disabled?: boolean; style?: StyleProp<ViewStyle>; says?: string }) {
    const { box, ink } = looks[look];
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={says ?? label} accessibilityState={{ disabled: disabled || busy, busy }} disabled={disabled || busy} onPress={onPress} style={({ pressed }) => [styles.button, box, (pressed || disabled) && { opacity: disabled ? 0.5 : 0.8 }, style]}>
            {busy ? <ActivityIndicator color={ink} /> : <>{Icon && <Icon size={19} color={ink} />}<Text weight={600} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} style={{ color: ink }}>{label}</Text></>}
        </Pressable>
    );
}

/** Buttons beside each other are always equally wide. */
export const Row = ({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) => <View style={[{ flexDirection: 'row', gap: 10 }, style]}>{children}</View>;
export const Half = ({ children }: { children: ReactNode }) => <View style={{ flex: 1 }}>{children}</View>;
export const Card = ({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) => <View style={[styles.card, style]}>{children}</View>;

export function Badge({ tone = 'plain', children }: { tone?: Tone; children: string }) {
    const [back, ink] = soft[tone];
    return <View style={{ backgroundColor: back, borderRadius: radius.pill, paddingHorizontal: 11, paddingVertical: 4, alignSelf: 'flex-start' }}><Text kind="small" weight={600} style={{ color: ink }}>{children}</Text></View>;
}

export function Notice({ tone = 'info', children }: { tone?: Tone; children: string }) {
    const [back, ink] = soft[tone];
    return <View accessibilityLiveRegion="polite" style={{ backgroundColor: back, borderRadius: radius.control, paddingHorizontal: 15, paddingVertical: 12 }}><Text style={{ color: ink }}>{children}</Text></View>;
}

export function Chip({ label, on = false, onPress, off, equal, wide }: { label: string; on?: boolean; onPress: () => void; off?: boolean; equal?: boolean; wide?: `${number}%` }) {
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={off ? `Take off ${label}` : label} accessibilityState={{ selected: on }} onPress={onPress} style={({ pressed }) => [styles.chip, equal && { flex: 1, minWidth: 48, paddingHorizontal: 0, justifyContent: 'center' }, wide && { width: wide, paddingHorizontal: 0, justifyContent: 'center' }, on ? { backgroundColor: color.action, borderColor: color.action } : off ? { backgroundColor: color.actionSoft, borderColor: color.actionSoft } : null, pressed && { opacity: 0.8 }]}>
            <Text weight={500} style={{ color: on ? '#ffffff' : off ? color.actionDark : color.ink }}>{label}</Text>{off && <X size={15} color={color.actionDark} />}
        </Pressable>
    );
}

export function Field({ label, help, error, ...rest }: TextInputProps & { label: string; help?: string; error?: string }) {
    const [focus, setFocus] = useState(false);
    return (
        <View style={{ gap: 6 }}>
            <Text weight={500}>{label}</Text>
            <TextInput accessibilityLabel={label} accessibilityHint={help} placeholderTextColor={color.inkSoft} maxFontSizeMultiplier={1.6} onFocus={() => setFocus(true)} onBlur={() => setFocus(false)} style={[styles.input, face(400), rest.multiline && { minHeight: 104, paddingTop: 12, textAlignVertical: 'top' }, focus && { borderColor: color.action, borderWidth: 2 }, error ? { borderColor: color.bad } : null]} {...rest} />
            {(error || help) && <Text kind="small" accessibilityLiveRegion={error ? 'assertive' : undefined} tone={error ? 'bad' : 'inkSoft'}>{error || help}</Text>}
        </View>
    );
}

export function Tick({ on, onChange, children, error }: { on: boolean; onChange: (on: boolean) => void; children: string; error?: string }) {
    return (
        <View>
            <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: on }} accessibilityLabel={children} onPress={() => onChange(!on)} style={{ flexDirection: 'row', gap: 12, minHeight: 44, alignItems: 'flex-start', paddingVertical: 4 }}>
                <View style={{ width: 26, height: 26, borderRadius: 6, borderWidth: on ? 0 : 2, borderColor: color.lineStrong, backgroundColor: on ? color.action : color.surface, alignItems: 'center', justifyContent: 'center' }}>{on && <Text weight={700} tone="white" style={{ lineHeight: 22 }}>✓</Text>}</View>
                <Text style={{ flex: 1 }}>{children}</Text>
            </Pressable>
            {error && <Text kind="small" tone="bad">{error}</Text>}
        </View>
    );
}

export function Empty({ icon: Icon, title, text, action }: { icon: LucideIcon; title: string; text: string; action?: { label: string; onPress: () => void } }) {
    return (
        <View style={{ alignItems: 'center', paddingHorizontal: 28, paddingVertical: 44, gap: 8 }}>
            <View style={{ width: 68, height: 68, borderRadius: 34, backgroundColor: color.actionSoft, alignItems: 'center', justifyContent: 'center', marginBottom: 6 }}><Icon size={30} color={color.actionDark} /></View>
            <Text kind="heading" style={{ textAlign: 'center' }}>{title}</Text><Text tone="inkSoft" style={{ textAlign: 'center' }}>{text}</Text>
            {action && <Button label={action.label} onPress={action.onPress} style={{ marginTop: 10, minWidth: 200 }} />}
        </View>
    );
}

export const Loading = () => <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 40 }}><ActivityIndicator size="large" color={color.action} accessibilityLabel="Loading" /></View>;
export const Failed = ({ words, again }: { words: string; again: () => void }) => <View style={{ padding: 24, gap: 14 }}><Notice tone="warn">{words}</Notice><Button label="Try again" onPress={again} /></View>;

/** A screen of one of the tabs: its name, one or two buttons, and what is on it. */
export function Screen({ title, note, right, children }: { title: string; note?: string; right?: ReactNode; children: ReactNode }) {
    return (
        <SafeAreaView edges={['top', 'left', 'right']} style={{ flex: 1, backgroundColor: color.canvas }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 16, paddingTop: 10, paddingBottom: 10 }}><View style={{ flex: 1 }}><Text kind="title">{title}</Text>{note && <Text tone="inkSoft">{note}</Text>}</View>{right}</View>
            {children}
        </SafeAreaView>
    );
}

export function Sheet({ title, open, onClose, children }: { title: string; open: boolean; onClose: () => void; children: ReactNode }) {
    const space = useSafeAreaInsets();
    return (
        <Modal visible={open} animationType="slide" transparent onRequestClose={onClose} statusBarTranslucent>
            <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, justifyContent: 'flex-end' }}>
                <Pressable accessibilityLabel="Close" onPress={onClose} style={[StyleSheet.absoluteFill, { backgroundColor: 'rgba(0,0,0,0.5)' }]} />
                <View accessibilityViewIsModal style={{ backgroundColor: color.surface, borderTopLeftRadius: 18, borderTopRightRadius: 18, maxHeight: '90%', width: '100%', maxWidth: 640, alignSelf: 'center' }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', paddingLeft: 20, paddingRight: 8, paddingTop: 10 }}><Text kind="heading" style={{ flex: 1 }}>{title}</Text><IconButton icon={X} says="Close" onPress={onClose} /></View>
                    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 20, paddingTop: 10, paddingBottom: 20 + space.bottom, gap: 16 }}>{children}</ScrollView>
                </View>
            </KeyboardAvoidingView>
        </Modal>
    );
}

export function IconButton({ icon: Icon, says, onPress, ink = color.ink, fill = 'none', style, dot = 0 }: { icon: LucideIcon; says: string; onPress: () => void; ink?: string; fill?: string; style?: StyleProp<ViewStyle>; dot?: number }) {
    return <Pressable accessibilityRole="button" accessibilityLabel={says} onPress={onPress} hitSlop={2} style={({ pressed }) => [{ width: 46, height: 46, alignItems: 'center', justifyContent: 'center', borderRadius: 23 }, pressed && { opacity: 0.6 }, style]}><Icon size={23} color={ink} fill={fill} />{dot > 0 && <View style={{ position: 'absolute', top: 1, right: 0, minWidth: 21, height: 21, borderRadius: 11, paddingHorizontal: 5, backgroundColor: color.search, alignItems: 'center', justifyContent: 'center' }}><Text kind="small" weight={600} tone="white">{dot > 99 ? '99+' : String(dot)}</Text></View>}</Pressable>;
}

/** One line that opens something. */
export function Line({ icon: Icon, title, detail, href, onPress, right, tone = 'ink' }: { icon?: LucideIcon; title: string; detail?: string; href?: Href; onPress?: () => void; right?: ReactNode; tone?: 'ink' | 'bad' }) {
    const router = useRouter();
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={detail ? `${title}. ${detail}` : title} onPress={onPress ?? (() => href && router.push(href))} style={({ pressed }) => [{ flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 58, paddingVertical: 10 }, pressed && { opacity: 0.6 }]}>
            {Icon && <Icon size={22} color={tone === 'bad' ? color.bad : color.inkSoft} />}
            <View style={{ flex: 1 }}><Text weight={600} tone={tone}>{title}</Text>{detail && <Text kind="small" tone="inkSoft">{detail}</Text>}</View>{right}
        </Pressable>
    );
}
export const Split = () => <View style={{ height: 1, backgroundColor: color.line }} />;

export function Face({ name, photo, size = 52 }: { name: string; photo: string | null; size?: number }) {
    const box = { width: size, height: size, borderRadius: size / 2 };
    return photo ? <Image source={{ uri: photo }} style={box} contentFit="cover" accessibilityLabel={name} /> : <View style={[box, { backgroundColor: color.action, alignItems: 'center', justifyContent: 'center' }]}><Text weight={600} tone="white" style={{ fontSize: size / 2.6 }}>{name.split(' ').slice(0, 2).map((one) => one[0]).join('').toUpperCase()}</Text></View>;
}

const styles = StyleSheet.create({
    button: { minHeight: 50, borderRadius: radius.control, paddingHorizontal: 14, flexDirection: 'row', gap: 9, alignItems: 'center', justifyContent: 'center' },
    card: { backgroundColor: color.surface, borderRadius: radius.card, borderWidth: 1, borderColor: color.line, padding: 16 },
    chip: { minHeight: 44, borderRadius: radius.pill, borderWidth: 1, borderColor: color.lineStrong, backgroundColor: color.surface, paddingHorizontal: 16, flexDirection: 'row', alignItems: 'center', gap: 7 },
    input: { minHeight: 50, borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.control, paddingHorizontal: 14, fontSize: 16, color: color.ink, backgroundColor: color.surface },
});

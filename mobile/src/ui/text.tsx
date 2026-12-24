import Constants from 'expo-constants';
import { Platform, Text as Plain, type TextProps, type TextStyle } from 'react-native';
import { color } from '@/brand';

const silka = Boolean((Constants.expoConfig?.extra as { hasSilka?: boolean } | undefined)?.hasSilka);
const faces = { 400: 'Silka-Regular', 500: 'Silka-Medium', 600: 'Silka-SemiBold', 700: 'Silka-Bold' } as const;
type Weight = keyof typeof faces;
/** Silka when its files are in the build, and the phone's own font when they are not. */
export const face = (weight: Weight = 400): TextStyle => (silka ? { fontFamily: faces[weight], ...(Platform.OS === 'web' ? { fontWeight: 'normal' } : {}) } : { fontWeight: String(weight) as TextStyle['fontWeight'] });

const kinds = { title: [27, 33, 700], heading: [20, 26, 700], strong: [17, 23, 600], body: [16, 23, 400], small: [14, 19, 400] } as const;

export function Text({ kind = 'body', tone = 'ink', weight, style, ...rest }: TextProps & { kind?: keyof typeof kinds; tone?: keyof typeof color | 'white'; weight?: Weight }) {
    const [size, line, usual] = kinds[kind];
    return <Plain maxFontSizeMultiplier={1.8} accessibilityRole={kind === 'title' || kind === 'heading' ? 'header' : undefined} style={[{ fontSize: size, lineHeight: line, color: tone === 'white' ? '#ffffff' : color[tone] }, face(weight ?? usual), style]} {...rest} />;
}

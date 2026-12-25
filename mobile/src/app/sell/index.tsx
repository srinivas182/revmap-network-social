import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { House } from 'lucide-react-native';
import { Linking, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call, site } from '@/lib/api';
import type { Sell, Tone } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Badge, Button, Card, Empty, Failed, Half, Loading, Row } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function SellScreen() { return <Gate why="Then you follow your sale here."><Inside /></Gate>; }

const steps: Record<string, [string, Tone, string]> = { private: ['Private', 'plain', 'Open'], checking: ['SRE checks', 'info', 'Open'], papers: ['Paper needed', 'warn', 'Send it'], choose: ['Choose how', 'good', 'Choose'], asked: ['Agents asked', 'info', 'Open'], answers: ['Answers here', 'good', 'Compare'] };
const web = (path: string) => void Linking.openURL(`${site}${path}`);

/** Papers, agents and payments are on the website. Here a seller follows the home. */
function Inside() {
    const router = useRouter();
    const all = useQuery({ queryKey: ['sell'], queryFn: () => call<Sell>('/sell') });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const { homes, cards } = all.data;
    const waiting = cards.filter((one) => !homes.some((home) => home.id === one.home));
    if (homes.length === 0 && waiting.length === 0) return <Card style={{ margin: 16 }}><Empty icon={House} title="Add your home" text="Do it on the website in two minutes. Only you see it. Or ask your agent to invite you." action={{ label: 'Open the website', onPress: () => web('/sell/cards/new') }} /></Card>;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            {homes.map((one) => (
                <View key={one.id} style={{ backgroundColor: color.surface, borderRadius: radius.card, borderWidth: 1, borderColor: color.line, overflow: 'hidden' }}>
                    <Pressable accessibilityRole="link" accessibilityLabel={one.address} onPress={() => router.push(`/sell/${one.id}`)}>{one.photo && <Image source={{ uri: one.photo }} style={{ width: '100%', aspectRatio: 1.8, backgroundColor: color.canvas }} contentFit="cover" />}<View style={{ padding: 14, paddingBottom: 0, gap: 5 }}><Badge tone={one.isLive || one.isEnded ? 'good' : 'info'}>{one.isDraft ? 'Being prepared' : one.statusLabel}</Badge><Text kind="heading">{one.address}</Text><Text tone="inkSoft">{one.byOwner ? 'You sell it yourself' : one.agent ? `With ${one.agent}` : one.price}</Text></View></Pressable>
                    <View style={{ padding: 14, gap: 12 }}>{one.numbers && <Row><Half><Text kind="small" tone="inkSoft">Looked, 7 days</Text><Text kind="title">{String(one.numbers.people)}</Text></Half><Half><Text kind="small" tone="inkSoft">Asked, 7 days</Text><Text kind="title">{String(one.numbers.questions)}</Text></Half></Row>}<Button label={one.isLive ? 'See it live' : 'Open'} onPress={() => router.push(`/sell/${one.id}`)} /></View>
                </View>
            ))}
            {waiting.map((one) => { const [label, tone, action] = steps[one.step] ?? ['Private', 'plain' as const, 'Open']; return <Card key={`c${one.id}`} style={{ gap: 8 }}><Badge tone={tone}>{one.step === 'answers' ? `${one.answers} ${one.answers === 1 ? 'answer' : 'answers'}` : label}</Badge><Text kind="heading">{one.address}</Text><Button look="line" label={`${action} on the website`} onPress={() => web(`/sell/cards/${one.id}`)} /></Card>; })}
        </ScrollView>
    );
}

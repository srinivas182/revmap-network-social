import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ChevronRight, HandCoins } from 'lucide-react-native';
import { RefreshControl, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import { cents, longDay } from '@/lib/format';
import type { Wallet } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Movements } from '@/ui/movements';
import { Button, Card, Empty, Failed, Line, Loading, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function WalletScreen() { return <Gate why="Then you see what is yours."><Inside /></Gate>; }

function Inside() {
    const router = useRouter();
    const all = useQuery({ queryKey: ['wallet'], queryFn: () => call<Wallet>('/wallet') });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    const wallet = all.data;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }} refreshControl={<RefreshControl refreshing={all.isRefetching} onRefresh={() => void all.refetch()} tintColor={color.action} />}>
            <View style={{ backgroundColor: color.action, borderRadius: radius.card, padding: 20, gap: 4 }}><Text tone="white">Available</Text><Text tone="white" weight={700} style={{ fontSize: 38, lineHeight: 46 }}>{cents(wallet.available)}</Text><Text kind="small" tone="white">{wallet.available < 0 ? 'A customer got money back after you were paid. We take this from your next rewards.' : wallet.available > 0 ? (wallet.canMove ? 'Yours. Move it to your bank when you like.' : 'Yours. Soon you can move it to your bank.') : 'Money comes here when a reward is ready.'}</Text>{(wallet.leaving ?? 0) > 0 && <Text kind="small" tone="white">{cents(wallet.leaving ?? 0)} on its way to your bank</Text>}{wallet.canMove && <Button look="line" label="Move to my bank" onPress={() => router.push('/payout')} style={{ marginTop: 10 }} />}</View>
            <View style={{ flexDirection: 'row', gap: 10 }}>{([['Pending', wallet.pending], ['Being checked', wallet.check]] as const).map(([label, sum]) => <Card key={label} style={{ flex: 1, gap: 2 }}><Text kind="small" tone="inkSoft">{label}</Text><Text kind="heading">{cents(sum)}</Text></Card>)}</View>
            <Card><Text kind="heading">{wallet.month}</Text>{wallet.rows.length === 0 ? <Empty icon={HandCoins} title="Nothing yet this month" text="Older months are in your statements." /> : <Movements rows={wallet.rows} />}</Card>
            {wallet.coming.length > 0 && <Card><Text kind="heading">Coming</Text>{wallet.coming.slice(0, 8).map((one, index) => <View key={index}>{index > 0 && <Split />}<View style={{ flexDirection: 'row', gap: 12, paddingVertical: 11 }}><View style={{ flex: 1 }}><Text weight={600}>{one.title}</Text><Text kind="small" tone="inkSoft">{one.isHeld ? 'Being checked' : one.on ? `Ready on ${longDay(one.on)}` : 'Waits for the sale'}</Text></View><Text weight={700}>{cents(one.cents)}</Text></View></View>)}</Card>}
            <Card style={{ paddingVertical: 4 }}><Line icon={HandCoins} title="My rewards" detail="Why you earned each one, and how it works" href="/rewards" />{wallet.statements.map((one) => <View key={one.key}><Split /><Line title={one.label} detail={one.isOver ? 'Statement' : 'Until today'} href={`/statement/${one.key}`} right={<ChevronRight size={20} color={color.inkSoft} />} /></View>)}</Card>
        </ScrollView>
    );
}

import { useQuery } from '@tanstack/react-query';
import { Stack, useLocalSearchParams } from 'expo-router';
import { FileText } from 'lucide-react-native';
import { ScrollView, View } from 'react-native';
import { call } from '@/lib/api';
import { cents } from '@/lib/format';
import type { Statement } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Movements } from '@/ui/movements';
import { Card, Empty, Failed, Loading, Notice, Split } from '@/ui/parts';
import { Text } from '@/ui/text';

export default function StatementScreen() { return <><Stack.Screen options={{ title: 'Statement' }} /><Gate why="Then you see your statement."><Inside /></Gate></>; }

function Inside() {
    const { key } = useLocalSearchParams<{ key: string }>();
    const found = useQuery({ queryKey: ['statement', key], queryFn: () => call<Statement>(`/wallet/${key}`) });
    if (found.isPending) return <Loading />;
    if (found.isError) return <Failed words={found.error.message} again={() => void found.refetch()} />;
    const one = found.data;
    const lines: [string, number][] = [['Available at the start', one.open], ...Object.entries(one.sums), ['Available at the end', one.close]];
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 50 }}>
            <Text kind="title">{one.label}</Text>
            {!one.isOver && <Notice>This time is not over, so the statement can still change.</Notice>}
            <Card>{lines.map(([name, sum], index) => <View key={name}>{index > 0 && <Split />}<View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12, paddingVertical: 11 }}><Text weight={index === lines.length - 1 ? 700 : 400}>{name}</Text><Text weight={700}>{cents(sum)}</Text></View></View>)}</Card>
            <Card>{one.rows.length === 0 ? <Empty icon={FileText} title="Nothing happened in this time" text="Choose another month in your wallet." /> : <Movements rows={one.rows} />}</Card>
            <Text kind="small" tone="inkSoft">A PDF, and a table for Excel, are in your wallet on the website.</Text>
        </ScrollView>
    );
}

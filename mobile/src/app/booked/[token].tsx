import { useMutation, useQuery } from '@tanstack/react-query';
import { Stack, useLocalSearchParams } from 'expo-router';
import { CalendarPlus } from 'lucide-react-native';
import { ScrollView } from 'react-native';
import { call } from '@/lib/api';
import { addToCalendar } from '@/lib/calendar';
import { hour, longDay } from '@/lib/format';
import type { Booked } from '@/lib/types';
import { Badge, Button, Card, Failed, Half, Loading, Notice, Row } from '@/ui/parts';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function BookedScreen() {
    const { token } = useLocalSearchParams<{ token: string }>();
    const toast = useToast();
    const found = useQuery({ queryKey: ['booked', token], queryFn: () => call<Booked>(`/call/${token}`) });
    const stop = useMutation({ mutationFn: () => call<{ message: string }>(`/call/${token}/cancel`, { method: 'POST' }), onSuccess: (answer) => { toast(answer.message); void found.refetch(); } });
    if (found.isPending) return <Loading />;
    if (found.isError) return <Failed words={found.error.message} again={() => void found.refetch()} />;
    const one = found.data;
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14 }}>
            <Stack.Screen options={{ title: 'Your call' }} />
            <Card style={{ gap: 8 }}>
                <Badge tone={one.isOff ? 'bad' : one.isOver ? 'plain' : 'good'}>{one.isOff ? 'Cancelled' : one.isOver ? 'Over' : 'Booked'}</Badge>
                <Text kind="title">{longDay(one.start, one.zone)}</Text><Text kind="strong">{hour(one.start, one.zone)} to {hour(one.end, one.zone)}</Text><Text>{one.with}{one.isOff || one.isOver ? '' : ` calls you on ${one.phone}`}</Text><Text tone="inkSoft">{one.about}</Text>
                {one.reason && <Notice>{one.reason}</Notice>}
            </Card>
            {!one.isOff && !one.isOver && <Row><Half><Button icon={CalendarPlus} look="line" label="My calendar" onPress={() => void addToCalendar({ title: `Call with ${one.with}`, place: 'By phone', start: one.start, end: one.end })} /></Half><Half><Button look="line" label="Cancel" busy={stop.isPending} onPress={() => stop.mutate()} /></Half></Row>}
            {stop.isError && <Notice tone="bad">{stop.error.message}</Notice>}
        </ScrollView>
    );
}

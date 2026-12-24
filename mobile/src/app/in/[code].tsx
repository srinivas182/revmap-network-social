import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { DoorClosed, PartyPopper } from 'lucide-react-native';
import { useState } from 'react';
import { ScrollView } from 'react-native';
import { call } from '@/lib/api';
import type { Door } from '@/lib/types';
import { Button, Empty, Failed, Loading, Notice } from '@/ui/parts';
import { errorsOf, PersonFields, usePerson } from '@/ui/person-form';
import { Text } from '@/ui/text';

/** One number for this arrival. Pressing again with a weak signal never counts a person twice. */
const newKey = () => 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));

export default function CheckIn() {
    const { code } = useLocalSearchParams<{ code: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const [key] = useState(newKey);
    const door = useQuery({ queryKey: ['door', code], queryFn: () => call<Door>(`/in/${code}`), staleTime: 0 });
    const open = door.data?.open ? door.data : null;
    const { person, set, body } = usePerson(open?.person);
    const arrive = useMutation({ mutationFn: () => call(`/in/${code}`, { method: 'POST', body: { ...body, agreement: open?.agreement, key } }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['visits'] }) });
    const errors = errorsOf(arrive.error);
    const inside = () => {
        if (door.isPending) return <Loading />;
        if (door.isError) return <Failed words={door.error.message} again={() => void door.refetch()} />;
        if (!open) return <Empty icon={DoorClosed} title="This open home has ended" text="Ask the agent for the newest code." action={{ label: 'Close', onPress: () => router.dismissTo('/') }} />;
        if (arrive.isSuccess) return <Empty icon={PartyPopper} title="Welcome, come in" text={`${open.host} knows that you are here.`} action={{ label: 'Done', onPress: () => router.dismissTo('/visits') }} />;
        return (
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 16, paddingBottom: 60 }}>
                <Text kind="heading">{open.address}</Text>
                <PersonFields person={person} set={set} errors={errors} agreement={open.agreement} />
                {arrive.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{arrive.error.message}</Notice>}
                <Button label="I am here" busy={arrive.isPending} onPress={() => arrive.mutate()} />
            </ScrollView>
        );
    };
    return <><Stack.Screen options={{ title: 'Check in' }} />{inside()}</>;
}

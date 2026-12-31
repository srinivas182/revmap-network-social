import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { CalendarCheck } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView } from 'react-native';
import { call } from '@/lib/api';
import type { Choices, Form } from '@/lib/types';
import { Button, Empty, Failed, Loading, Notice } from '@/ui/parts';
import { errorsOf, PersonFields, usePerson } from '@/ui/person-form';
import { PickTime, type Pick } from '@/ui/pick-time';

export default function Book() {
    const { id, time } = useLocalSearchParams<{ id: string; time?: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const form = useQuery({ queryKey: ['book', id], queryFn: () => call<Form & Choices & { members?: true }>(`/homes/${id}/book`), staleTime: 0 });
    const { person, set, body } = usePerson(form.data);
    const [pick, setPick] = useState<Pick>(time ? { visit: Number(time) } : null);
    const send = useMutation({ mutationFn: () => call<{ asked: boolean; mine: boolean }>(`/homes/${id}/book`, { method: 'POST', body: { ...body, ...(pick ?? {}), agreement: form.data?.agreement } }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['visits'] }) });
    if (form.isPending) return <Loading />;
    if (form.isError) return <Failed words={form.error.message} again={() => void form.refetch()} />;
    if (form.data?.members) return <Empty icon={CalendarCheck} title="Sign in to see the times" text="It is free. Then you choose a time and book." action={{ label: 'Sign in', onPress: () => router.push('/sign-in') }} />;
    if (send.data) return <Empty icon={CalendarCheck} title={send.data.asked ? 'We asked the agent' : 'You are booked'} text={send.data.asked ? 'You hear from us when they say yes.' : 'The time is in your email too, ready for your calendar.'} action={send.data.mine ? { label: 'See my visits', onPress: () => router.dismissTo('/visits') } : { label: 'Done', onPress: () => router.back() }} />;
    const errors = errorsOf(send.error);
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 18, paddingBottom: 60 }}>
                <PickTime choices={form.data} pick={pick} onPick={setPick} error={errors.visit ?? errors.at} />
                <PersonFields person={person} set={set} errors={errors} agreement={form.data.agreement} />
                {send.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{send.error.message}</Notice>}
                <Button label={pick !== null && 'at' in pick ? 'Ask for this time' : 'Book'} busy={send.isPending} disabled={pick === null} onPress={() => send.mutate()} />
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

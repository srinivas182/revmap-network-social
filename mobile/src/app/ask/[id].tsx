import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Check } from 'lucide-react-native';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View } from 'react-native';
import { call } from '@/lib/api';
import type { Form } from '@/lib/types';
import { Button, Chip, Empty, Failed, Field, Loading, Notice } from '@/ui/parts';
import { errorsOf, PersonFields, usePerson } from '@/ui/person-form';
import { Text } from '@/ui/text';

const wishes = [['visit', 'See it'], ['price', 'Price guide'], ['contract', 'Contract'], ['question', 'Ask something']] as const;

export default function Ask() {
    const { id, rent, words = '' } = useLocalSearchParams<{ id: string; rent?: string; words?: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const form = useQuery({ queryKey: ['ask', id], queryFn: () => call<Form>(`/ask/home/${id}`), staleTime: 0 });
    const { person, set, body } = usePerson(form.data);
    const [message, setMessage] = useState(words);
    const [wants, setWants] = useState<string[]>([]);
    const send = useMutation({ mutationFn: () => call<{ talk: number | null }>(`/ask/home/${id}`, { method: 'POST', body: { ...body, message, wants, agreement: form.data?.agreement } }), onSuccess: () => void cache.invalidateQueries({ queryKey: ['talks'] }) });
    if (form.isPending) return <Loading />;
    if (form.isError) return <Failed words="This form is not open now. Please call instead." again={() => void form.refetch()} />;
    if (send.data) return <Empty icon={Check} title={`Sent to ${form.data.to}`} text={send.data.talk ? 'The answer comes in your messages.' : 'They answer you directly.'} action={send.data.talk ? { label: 'Open it', onPress: () => router.replace(`/talk/${send.data.talk}`) } : { label: 'Done', onPress: () => router.back() }} />;
    const errors = errorsOf(send.error);
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 16, paddingBottom: 60 }}>
                <View style={{ gap: 9 }}><Text weight={500}>What do you want?</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{wishes.filter(([key]) => rent !== '1' || key !== 'contract').map(([key, label]) => <Chip key={key} label={label} on={wants.includes(key)} onPress={() => setWants(wants.includes(key) ? wants.filter((one) => one !== key) : [...wants, key])} />)}</View></View>
                <Field label="Your message" multiline maxLength={2000} value={message} onChangeText={setMessage} error={errors.message} />
                <PersonFields person={person} set={set} errors={errors} agreement={form.data.agreement} />
                {send.isError && Object.keys(errors).length === 0 && <Notice tone="bad">{send.error.message}</Notice>}
                <Button label="Send" busy={send.isPending} onPress={() => send.mutate()} />
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

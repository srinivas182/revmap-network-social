import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { View } from 'react-native';
import { call, Problem } from '@/lib/api';
import type { Filters } from '@/lib/types';
import { Button, Chip, Field } from './parts';
import { Text } from './text';
import { useToast } from './toast';

const often = [['instant', 'At once'], ['daily', 'Each day'], ['weekly', 'Each week']] as const;

export function SaveSearch({ name: first, filters, done }: { name: string; filters: Filters; done: () => void }) {
    const [name, setName] = useState(first);
    const [when, setWhen] = useState<string>('instant');
    const cache = useQueryClient();
    const toast = useToast();
    const save = useMutation({ mutationFn: () => call<{ message: string }>('/saved/searches', { method: 'POST', body: { name, often: when, filters } }), onSuccess: (answer) => { toast(answer.message); void cache.invalidateQueries({ queryKey: ['saved'] }); done(); } });
    const errors = save.error instanceof Problem ? save.error.errors : {};
    return (
        <>
            <Field label="Name" value={name} onChangeText={setName} maxLength={120} error={errors.name ?? (save.isError && !errors.often ? save.error.message : undefined)} />
            <View style={{ gap: 9 }}><Text weight={500}>Email me</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{often.map(([key, label]) => <Chip key={key} label={label} on={when === key} onPress={() => setWhen(key)} />)}</View></View>
            <Text tone="inkSoft">Each home comes once. Stop any time with one press.</Text>
            <Button label="Save" busy={save.isPending} onPress={() => save.mutate()} />
        </>
    );
}

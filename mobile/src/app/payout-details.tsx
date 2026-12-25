import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useRef, useState, type ComponentRef } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, View } from 'react-native';
import { color, radius } from '@/brand';
import { call } from '@/lib/api';
import type { TaxForm } from '@/lib/types';
import { Gate } from '@/ui/gate';
import { Button, Card, Chip, Failed, Field, Half, Loading, Notice, Row, Tick } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function DetailsScreen() { return <Gate why="Then you can say where your money goes."><Inside /></Gate>; }

function Inside() {
    const all = useQuery({ queryKey: ['payout-details'], queryFn: () => call<TaxForm>('/payout/details'), gcTime: 0 });
    if (all.isPending) return <Loading />;
    if (all.isError) return <Failed words={all.error.message} again={() => void all.refetch()} />;
    return <Steps form={all.data} />;
}

type Data = { kind: string; tax: string; abn: string; name: string; street: string; suburb: string; state: string; postcode: string; holder: string; bsb: string; number: string; signed: string };
type Seen = { words: string; name: string | null; gst: boolean | null };
const labels = ['Who', 'Tax', 'Address', 'Bank', 'Sign'];
const where: Record<string, number> = { kind: 0, tax: 1, abn: 1, name: 2, street: 2, suburb: 2, state: 2, postcode: 2, holder: 3, bsb: 3, number: 3 };

/** The same five steps as on the website, one question on each screen. */
function Steps({ form: { kinds, states, percent, over, days, now, me } }: { form: TaxForm }) {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const scroll = useRef<ComponentRef<typeof ScrollView>>(null);
    const [data, setData] = useState<Data>({ kind: now?.kind ?? '', tax: now?.tax ?? '', abn: now?.abn ?? '', name: now?.name ?? me, street: now?.street ?? '', suburb: now?.suburb ?? '', state: now?.state ?? '', postcode: now?.postcode ?? '', holder: '', bsb: '', number: '', signed: '' });
    const [agree, setAgree] = useState(false);
    const [step, setStep] = useState(0);
    const [seen, setSeen] = useState<Seen | null>(null);
    const [newBank, setNewBank] = useState(now === null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const isPerson = data.kind === 'person';
    const put = (name: keyof Data) => (value: string) => setData((was) => ({ ...was, [name]: value }));
    const go = (to: number) => { setStep(to); scroll.current?.scrollTo({ y: 0, animated: false }); };
    const need = (...names: (keyof Data)[]) => { const empty = names.filter((name) => data[name].trim() === ''); setErrors(Object.fromEntries(empty.map((name) => [name, 'Please fill this in.']))); return empty.length === 0; };
    const check = useMutation({
        mutationFn: () => call<Seen>('/payout/details/check', { method: 'POST', body: { kind: data.kind, tax: isPerson ? data.tax : null, abn: data.abn } }),
        onSuccess: (found) => { setErrors({}); setSeen(found); if (!isPerson && found.name && now?.kind !== data.kind) put('name')(found.name); go(2); }, onError: (problem) => setErrors(Object.keys(errorsOf(problem)).length > 0 ? errorsOf(problem) : { abn: problem.message }),
    });
    const save = useMutation({
        mutationFn: () => call<{ message: string }>('/payout/details', { method: 'POST', body: { ...data, agree } }),
        onSuccess: (answer) => { toast(answer.message); void cache.invalidateQueries({ queryKey: ['payout'] }); router.back(); },
        onError: (problem) => { const found = errorsOf(problem); setErrors(Object.keys(found).length > 0 ? found : { agree: problem.message }); go(Math.min(4, ...Object.keys(found).map((key) => where[key] ?? 4))); },
    });
    const next = () => {
        if (step === 0) { if (data.kind === '') setErrors({ kind: 'Choose one.' }); else { setErrors({}); go(1); } }
        else if (step === 1) { if (isPerson && data.tax === '') setErrors({ tax: 'Choose one.' }); else check.mutate(); }
        else if (step === 2) { if (need('name', 'street', 'suburb', 'state', 'postcode')) go(3); }
        else if (step === 3) { if (!newBank || need('holder', 'bsb', 'number')) go(4); }
        else save.mutate();
    };
    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
            <ScrollView ref={scroll} keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }}>
                <View accessible accessibilityLabel={`Step ${step + 1} of 5: ${labels[step] ?? ''}`} style={{ flexDirection: 'row', gap: 6 }}>{labels.map((label, at) => <View key={label} style={{ flex: 1, gap: 4 }}><View style={{ height: 6, borderRadius: 3, backgroundColor: at <= step ? color.action : color.lineStrong }} /><Text kind="small" weight={at === step ? 600 : 400} tone={at === step ? 'ink' : 'inkSoft'}>{label}</Text></View>)}</View>
                {now?.status === 'refused' && now.reason && <Notice tone="warn">{now.reason}</Notice>}
                <Card style={{ gap: 14 }}>
                    {step === 0 && <><Text kind="heading">Who earns the money?</Text>{kinds.map((one) => <Pick key={one.key} title={one.label} on={data.kind === one.key} onPress={() => { setErrors({}); setData((was) => ({ ...was, kind: one.key, name: one.key === 'person' ? me : was.name === me ? '' : was.name })); }} />)}{errors.kind && <Text tone="bad">{errors.kind}</Text>}</>}
                    {step === 1 && <>
                        <Text kind="heading">{isPerson ? 'Do you do this as a business?' : 'What is the ABN?'}</Text>
                        {isPerson && <><Pick title="No, it is a hobby or private" text="Nothing is held back. You sign this once." on={data.tax === 'hobby'} onPress={() => put('tax')('hobby')} /><Pick title="Yes, and I have an ABN" text="Nothing is held back." on={data.tax === 'abn'} onPress={() => put('tax')('abn')} /><Pick title="Yes, but I have no ABN" text={`Above $${over} in a tax year we must send ${percent}% to the tax office.`} on={data.tax === 'none'} onPress={() => put('tax')('none')} /></>}
                        {errors.tax && <Text tone="bad">{errors.tax}</Text>}
                        {!isPerson || data.tax === 'abn' ? <Field label="ABN" help="11 numbers. We look it up in the government register." keyboardType="number-pad" value={data.abn} onChangeText={put('abn')} error={errors.abn} /> : errors.abn && <Text tone="bad">{errors.abn}</Text>}
                        <Text kind="small" tone="inkSoft">Not sure? Look at business.gov.au or ask an accountant. We cannot give tax advice.</Text>
                    </>}
                    {step === 2 && <>
                        <Text kind="heading">Name and address for the papers</Text>
                        {seen?.name && <Notice tone="good">{`The register knows this ABN: ${seen.name}${seen.gst ? ', registered for GST' : ''}.`}</Notice>}
                        <Field label={isPerson ? 'Your full legal name' : 'Legal name'} autoComplete="name" value={data.name} onChangeText={put('name')} error={errors.name} />
                        <Field label="Street and number" autoComplete="street-address" value={data.street} onChangeText={put('street')} error={errors.street} />
                        <Field label="Suburb" value={data.suburb} onChangeText={put('suburb')} error={errors.suburb} />
                        <View style={{ gap: 8 }}><Text weight={500}>State</Text>{[states.slice(0, 4), states.slice(4)].map((some, at) => <Row key={at}>{some.map((one) => <Chip key={one} equal label={one} on={data.state === one} onPress={() => put('state')(one)} />)}</Row>)}{errors.state && <Text kind="small" tone="bad">{errors.state}</Text>}</View>
                        <Field label="Postcode" keyboardType="number-pad" maxLength={4} autoComplete="postal-code" value={data.postcode} onChangeText={put('postcode')} error={errors.postcode} />
                    </>}
                    {step === 3 && <>
                        <Text kind="heading">Where should the money go?</Text>
                        {!newBank && now ? <><Text>Your account ending in {now.bankEnd}</Text><Button look="line" label="Use another account" onPress={() => setNewBank(true)} /></> : <>
                            <Field label="Name on the account" help="Your own account, or that of the organisation." autoComplete="off" value={data.holder} onChangeText={put('holder')} error={errors.holder} />
                            <Field label="BSB" placeholder="000-000" keyboardType="numbers-and-punctuation" maxLength={7} autoComplete="off" value={data.bsb} onChangeText={put('bsb')} error={errors.bsb} />
                            <Field label="Account number" keyboardType="number-pad" maxLength={12} autoComplete="off" value={data.number} onChangeText={put('number')} error={errors.number} />
                            <Notice>{`We pay a new account after ${days} days, and tell you by email. So a thief who changes it gets nothing.`}</Notice>
                        </>}
                    </>}
                    {step === 4 && <>
                        <Text kind="heading">Read and sign</Text>
                        <View style={{ backgroundColor: color.canvas, borderRadius: radius.control, padding: 14 }}><Text>{seen?.words ?? ''}</Text></View>
                        <Field label="Type your full name to sign" autoComplete="off" value={data.signed} onChangeText={put('signed')} error={errors.signed} />
                        <Tick on={agree} onChange={setAgree} error={errors.agree}>I read this, and it is true.</Tick>
                    </>}
                    <Row>{step > 0 && <Half><Button look="line" label="Back" onPress={() => go(step - 1)} /></Half>}<Half><Button label={step === 4 ? 'Sign and save' : 'Next'} busy={check.isPending || save.isPending} onPress={next} /></Half></Row>
                </Card>
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

const Pick = ({ title, text, on, onPress }: { title: string; text?: string; on: boolean; onPress: () => void }) => <Pressable accessibilityRole="radio" accessibilityState={{ checked: on }} accessibilityLabel={text ? `${title}. ${text}` : title} onPress={onPress} style={{ minHeight: 56, justifyContent: 'center', borderRadius: radius.control, borderWidth: on ? 2 : 1, borderColor: on ? color.action : color.lineStrong, backgroundColor: on ? color.actionSoft : color.surface, paddingHorizontal: 15, paddingVertical: 11 }}><Text weight={600}>{title}</Text>{text && <Text kind="small" tone="inkSoft">{text}</Text>}</Pressable>;

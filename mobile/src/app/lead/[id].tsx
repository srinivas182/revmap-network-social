import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { BellRing, House, MessageCircle, Phone, StickyNote } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, ScrollView, View } from 'react-native';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { ago, day, hour } from '@/lib/format';
import { soon } from '@/lib/say';
import type { OneLead, Stage } from '@/lib/types';
import { Badge, Button, Card, Chip, Failed, Field, Half, Line, Loading, Notice, Row, Sheet, Split } from '@/ui/parts';
import { Gate } from '@/ui/gate';
import { errorsOf } from '@/ui/person-form';
import { Heat } from '@/ui/heat';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';


const did: Record<string, string> = { came: 'Asked', again: 'Asked again', note: 'Note', call: 'Call', chat: 'Answered in messages', email: 'Email sent', moved: 'Moved to', given: 'Given to', reminder: 'Reminder set', booked: 'Booked a visit', visited: 'Came to see it', feedback: 'Told us after the visit', cancelled: 'Cancelled the visit' };
/** Reminders are set and shown in the time of the office, as on the website. */
const office = 'Australia/Melbourne';
const whys = ['Too expensive', 'Chose someone else', 'No answer', 'Not a real question', 'Changed their mind'];

export default function LeadScreen() {
    return <><Stack.Screen options={{ title: 'Lead' }} /><Gate why="Then you see who asked."><Inside /></Gate></>;
}

function Inside() {
    const { id, called } = useLocalSearchParams<{ id: string; called?: string }>();
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const one = useQuery({ queryKey: ['lead', id], queryFn: () => call<OneLead>(`/leads/${id}`) });
    const [open, setOpen] = useState<'called' | 'note' | 'remind' | 'email' | null>(called ? 'called' : null);
    const [ending, setEnding] = useState<Stage | null>(null);
    const [words, setWords] = useState('');
    const [value, setValue] = useState('');
    const act = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'PUT'; body: object }) => call<{ message: string }>(`/leads/${id}/${path}`, { method, body }), onSuccess: (answer) => { toast(answer.message); setOpen(null); setEnding(null); setWords(''); for (const key of ['lead', 'leads', 'today']) void cache.invalidateQueries({ queryKey: [key] }); } });
    if (one.isPending) return <Loading />;
    if (one.isError) return <Failed words={one.error.message} again={() => void one.refetch()} />;
    const { lead, stages, talk, canEmail, events } = one.data;
    const errors = errorsOf(act.error);
    const problem = act.isError && Object.keys(errors).length === 0 ? <Notice tone="bad">{act.error.message}</Notice> : null;
    const ring = () => { void Linking.openURL(`tel:${(lead.phone ?? '').replace(/[^\d+]/g, '')}`); setTimeout(() => setOpen('called'), 800); };
    return (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 60 }}>
            <Card style={{ gap: 9 }}>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 9 }}><Text kind="title">{lead.name}</Text><Heat lead={lead} />{lead.waiting && <Badge tone={lead.late ? 'bad' : 'info'}>{`Waits ${ago(lead.at)}`}</Badge>}</View>
                {lead.wants.length > 0 && <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 7 }}>{lead.wants.map((wish) => <Badge key={wish} tone="info">{wish}</Badge>)}</View>}
                {lead.message && <View style={{ borderLeftWidth: 4, borderColor: color.lineStrong, paddingLeft: 13 }}><Text kind="strong" weight={400}>{lead.message}</Text></View>}
                {lead.reasons.length > 0 && <Text kind="small" tone="inkSoft">{lead.score} of 100: {lead.reasons.map((reason) => reason.toLowerCase()).join(', ')}.</Text>}
                {lead.cleared ? <Notice>This lead is old, so the personal details are removed.</Notice> : <>
                    {lead.phone && <Button icon={Phone} label={`Call ${lead.phone}`} onPress={ring} />}
                    {talk ? <Button look={lead.phone ? 'line' : 'action'} icon={MessageCircle} label="Open the messages" onPress={() => router.push(`/talk/${talk}`)} /> : lead.email && canEmail ? <Button look={lead.phone ? 'line' : 'action'} icon={MessageCircle} label="Write" onPress={() => setOpen('email')} /> : null}
                    <Row><Half><Button look="line" icon={StickyNote} label="Note" onPress={() => setOpen('note')} /></Half><Half><Button look="line" icon={BellRing} label="Remind" onPress={() => setOpen('remind')} /></Half></Row>
                </>}
                {lead.remindAt && <Notice tone="warn">{`Reminder: ${day(lead.remindAt, office)}, ${hour(lead.remindAt, office)}${lead.remindOf ? `. ${lead.remindOf}` : ''}`}</Notice>}
            </Card>
            {lead.home && <Card style={{ paddingVertical: 2 }}><Line icon={House} title={lead.about} href={`/home/${lead.home}`} /></Card>}
            <Card style={{ gap: 11 }}><Text kind="strong">How far is it?</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{stages.map((stage) => <Chip key={stage.id} label={stage.name} on={stage.id === lead.stage} onPress={() => { if (stage.id === lead.stage) return; if (stage.kind === 'open') act.mutate({ path: 'stage', method: 'PUT', body: { stage: stage.id } }); else setEnding(stage); }} />)}</View></Card>
            <Card><Text kind="strong" style={{ paddingBottom: 4 }}>What happened</Text>{events.map((event, index) => <View key={event.id}>{index > 0 && <Split />}<View style={{ paddingVertical: 11, gap: 2 }}><Text weight={600}>{did[event.kind] ?? event.kind}{['moved', 'given'].includes(event.kind) && event.words ? ` ${event.words}` : ''}</Text>{event.words && !['moved', 'given'].includes(event.kind) ? <Text>{event.words}</Text> : null}<Text kind="small" tone="inkSoft">{event.who ?? lead.name}, {day(event.at)}, {hour(event.at)}</Text></View></View>)}</Card>
            <Sheet title="How did it go?" open={open === 'called'} onClose={() => setOpen(null)}><Field label="Note (you can leave it empty)" multiline value={words} onChangeText={setWords} maxLength={2000} />{problem}<Button label="We spoke" busy={act.isPending} onPress={() => act.mutate({ path: 'called', method: 'POST', body: { how: 'spoke', words: words || null } })} /><Row><Half><Button look="line" label="Voicemail" onPress={() => act.mutate({ path: 'called', method: 'POST', body: { how: 'message', words: words || null } })} /></Half><Half><Button look="line" label="No answer" onPress={() => act.mutate({ path: 'called', method: 'POST', body: { how: 'none', words: words || null } })} /></Half></Row><Text kind="small" tone="inkSoft">With no answer or a voicemail, we remind you tomorrow at 10.</Text></Sheet>
            <Sheet title="Add a note" open={open === 'note'} onClose={() => setOpen(null)}><Field label="Note" multiline value={words} onChangeText={setWords} maxLength={2000} error={errors.words} />{problem}<Button label="Save" busy={act.isPending} onPress={() => act.mutate({ path: 'note', method: 'POST', body: { kind: 'note', words } })} /></Sheet>
            <Sheet title="Remind me" open={open === 'remind'} onClose={() => setOpen(null)}><Field label="What about?" value={words} onChangeText={setWords} maxLength={120} /><Text tone="inkSoft">At 10 in the morning, Melbourne time.</Text><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{([[1, 'Tomorrow'], [3, 'In 3 days'], [7, 'In a week'], [30, 'In a month']] as const).map(([days, label]) => <Chip key={days} label={label} onPress={() => act.mutate({ path: 'reminder', method: 'PUT', body: { at: soon(days), of: words || null } })} />)}</View>{problem}</Sheet>
            <Sheet title={`Write to ${lead.name.split(' ')[0]}`} open={open === 'email'} onClose={() => setOpen(null)}><Field label="Message" multiline value={words} onChangeText={setWords} maxLength={4000} help="We add a greeting and your name." error={errors.words} />{problem}<Button label="Send" busy={act.isPending} disabled={words.trim() === ''} onPress={() => act.mutate({ path: 'email', method: 'POST', body: { subject: `About ${lead.about}`.slice(0, 120), words } })} /></Sheet>
            <Sheet title={ending ? `${lead.name}: ${ending.name}` : ''} open={ending !== null} onClose={() => setEnding(null)}>{ending?.kind === 'won' ? <><Field label="Final price ($)" help="Only you see this." inputMode="numeric" value={value} onChangeText={(text) => setValue(text.replace(/\D/g, '').slice(0, 9))} /><Button label="Save" busy={act.isPending} onPress={() => act.mutate({ path: 'stage', method: 'PUT', body: { stage: ending.id, value: value || null } })} /></> : whys.map((why) => <Button key={why} look="line" label={why} onPress={() => act.mutate({ path: 'stage', method: 'PUT', body: { stage: ending?.id, why } })} />)}{problem}</Sheet>
        </ScrollView>
    );
}

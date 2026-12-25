import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { BotMessageSquare, Lightbulb, Bell, Building2, CalendarDays, Check, CircleHelp, FileText, Fingerprint, HandCoins, HeartHandshake, Gavel, Lock, KeyRound, Megaphone, Heart, LogOut, QrCode, Share2, Sparkles, UserX, Users } from 'lucide-react-native';
import { useEffect, useState } from 'react';
import { Linking, Platform, ScrollView, Switch, View } from 'react-native';
import { color } from '@/brand';
import { sharePage } from '@/lib/share';
import { call, version } from '@/lib/api';
import { canLock, useSession } from '@/lib/session';
import { Badge, Button, Card, Face, Half, Line, Notice, Row, Screen, Sheet, Split, Tick } from '@/ui/parts';
import { errorsOf } from '@/ui/person-form';
import { Text } from '@/ui/text';
import { useToast } from '@/ui/toast';

export default function More() {
    const router = useRouter();
    const cache = useQueryClient();
    const toast = useToast();
    const { me, start, signedIn, close, hasLock, setLock } = useSession();
    const count = useQuery<{ alerts: number }>({ queryKey: ['count'], enabled: false });
    const [open, setOpen] = useState<'roles' | 'close' | null>(null);
    const [mayLock, setMayLock] = useState(false);
    const [sure, setSure] = useState(false);
    useEffect(() => { void canLock().then(setMayLock); }, []);
    const role = useMutation({ mutationFn: (id: string) => call<{ message: string }>('/role', { method: 'POST', body: { id } }), onSuccess: (answer) => { setOpen(null); toast(answer.message); void cache.invalidateQueries(); }, onError: (problem) => toast(problem.message) });
    const leave = useMutation({ mutationFn: () => call<{ message: string }>('/account/close', { method: 'POST', body: { sure } }), onSuccess: (answer) => { setOpen(null); toast(answer.message); void close(); } });
    const web = (link: string | undefined) => { if (link) void WebBrowser.openBrowserAsync(link); };
    const works = me?.mayLeads ?? false;
    return (
        <Screen title="More">
            <ScrollView contentContainerStyle={{ padding: 16, paddingTop: 4, gap: 14, paddingBottom: 40 }}>
                {signedIn && me ? <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}><Face name={me.name} photo={null} /><View style={{ flex: 1 }}><Text kind="strong">{me.name}</Text><Text kind="small" tone="inkSoft">{me.role?.agency ?? me.role?.label ?? me.email}</Text></View></Card>
                    : <Card style={{ gap: 12 }}><Text kind="heading">Save homes, book visits and write to agents</Text><Row><Half><Button label="Sign in" onPress={() => router.push('/sign-in')} /></Half><Half><Button look="line" label="Join" onPress={() => web(start?.links.join)} /></Half></Row></Card>}
                <Card style={{ paddingVertical: 4 }}>
                    {signedIn && <><Line icon={Bell} title="Alerts" detail="What came, and when your phone may ring" href="/alerts" right={count.data?.alerts ? <Badge tone="bad">{String(count.data.alerts)}</Badge> : undefined} /><Split /></>}
                    {works && <><Line icon={Heart} title="Saved homes" href="/saved" /><Split />{start?.on.visits && <><Line icon={CalendarDays} title="My visits" href="/visits" /><Split /></>}</>}
                    {start?.on.visits && <><Line icon={QrCode} title="Check in at an open home" href="/scan" /><Split /></>}
                    {start?.on.assistant && <><Line icon={Sparkles} title="Ask SRE" detail="Finds homes and answers questions" href="/assistant" /><Split /></>}
                    {signedIn && start?.on.earn && <><Line icon={Megaphone} title="Share and earn" detail="Good homes to share, with words and pictures" href="/share" /><Split /></>}
                    {signedIn && start?.on.groups && me?.role?.key === 'community' && <><Line icon={HeartHandshake} title="My group" detail="What it raised, and what needs your yes" href="/group" /><Split /></>}
                    {signedIn && start?.on.early && !works && <><Line icon={Lock} title="Early Access" detail="Homes that members see first" href="/early" /><Split /></>}
                    {signedIn && start?.on.offers && <><Line icon={Gavel} title="Offers" detail="What you offered, and offers for your homes" href="/offers" /><Split /></>}
                    {signedIn && start?.on.sellers && me?.role?.key === 'seller' && <><Line icon={KeyRound} title="My home" detail="Who looks, asks and visits" href="/sell" /><Split /></>}
                    {signedIn && start?.on.ideas && <><Line icon={Lightbulb} title="Ideas" detail="Tell us what would help, or what is wrong" href="/ideas" /><Split /></>}
                    {signedIn && start?.on.calls && <><Line icon={BotMessageSquare} title="My assistant" detail="Calls and leads that Ask SRE brings you" href="/my-assistant" /><Split /></>}
                    {signedIn && (start?.on.wallet || start?.on.rewards) && <><Line icon={HandCoins} title={start.on.wallet ? 'My wallet' : 'My rewards'} detail="What you earned, and why" href={start.on.wallet ? '/wallet' : '/rewards'} /><Split /></>}
                    {me?.shareLink && <Line icon={Share2} title="Share your own link" detail="We remember who you introduced" onPress={() => void sharePage('/', 'Social Real Estate', me.shareLink ?? '')} />}
                </Card>
                {signedIn && <Card style={{ paddingVertical: 4 }}>
                    {(me?.roles.length ?? 0) > 1 && <><Line icon={Users} title="Login As" detail={me?.role?.label} onPress={() => setOpen('roles')} /><Split /></>}
                    {mayLock && <><View style={{ flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 58 }}><Fingerprint size={22} color={color.inkSoft} /><View style={{ flex: 1 }}><Text weight={600}>{Platform.OS === 'ios' ? 'Open with Face ID or Touch ID' : 'Open with face or fingerprint'}</Text></View><Switch accessibilityLabel="Open with face or fingerprint" value={hasLock} onValueChange={(on) => void setLock(on).then((done) => { if (!done) toast('That did not work. Try again.'); })} thumbColor="#ffffff" ios_backgroundColor={color.lineStrong} trackColor={{ true: color.action, false: color.lineStrong }} /></View><Split /></>}
                    <Line icon={LogOut} title="Sign out" onPress={() => void close()} /><Split /><Line icon={UserX} tone="bad" title="Close my account" onPress={() => setOpen('close')} />
                </Card>}
                <Card style={{ paddingVertical: 4 }}><Line icon={CircleHelp} title="Help" onPress={() => web(start?.links.help)} /><Split /><Line icon={Building2} title="The website" onPress={() => void Linking.openURL(start?.links.site ?? '')} /><Split /><Line icon={FileText} title="Privacy Policy" onPress={() => web(start?.links.privacy)} /><Split /><Line icon={FileText} title="Terms of Use" onPress={() => web(start?.links.terms)} /></Card>
                <Text kind="small" tone="inkSoft" style={{ textAlign: 'center' }}>Version {version}. Address places: G-NAF Core © Geoscape Australia. Maps: © OpenStreetMap contributors.</Text>
            </ScrollView>
            <Sheet title="Login As" open={open === 'roles'} onClose={() => setOpen(null)}>{me?.roles.filter((one) => one.key !== 'admin').map((one) => <Line key={one.id} title={one.label} detail={one.agency ?? (one.approved ? undefined : 'Needs your details on the website')} onPress={() => role.mutate(one.id)} right={one.id === me.role?.id ? <Check size={21} color={color.actionDark} /> : undefined} />)}</Sheet>
            <Sheet title="Close your account" open={open === 'close'} onClose={() => setOpen(null)}><Text>You are signed out everywhere at once. For 14 days you can come back by signing in. After that we remove your name, contact details, saved homes and coming visits, and nobody can bring them back.</Text><Text>Questions you sent to an agent stay with that agent for as long as our Privacy Policy says. Invoices stay for as long as tax law asks.</Text><Tick on={sure} onChange={setSure} error={errorsOf(leave.error).sure}>I want to close my account.</Tick>{leave.isError && !errorsOf(leave.error).sure && <Notice tone="bad">{leave.error.message}</Notice>}<Row><Half><Button look="line" label="Keep it" onPress={() => setOpen(null)} /></Half><Half><Button look="danger" label="Close it" busy={leave.isPending} onPress={() => leave.mutate()} /></Half></Row></Sheet>
        </Screen>
    );
}

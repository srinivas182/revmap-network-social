import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { ArrowLeft, CalendarPlus, CirclePlay, GraduationCap, Heart, HeartHandshake, House, Lock, MapPin, Navigation, Phone, Share2, Sparkles, SquareDashed } from 'lucide-react-native';
import { useState, type ReactNode } from 'react';
import { Linking, Platform, Pressable, ScrollView, Share, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color, radius } from '@/brand';
import { call, site } from '@/lib/api';
import { addToCalendar } from '@/lib/calendar';
import { day, formatNumber, hour, landSize, plainDay } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { Gone, Home, Made } from '@/lib/types';
import { Gallery } from '@/ui/gallery';
import { helps, whole } from '@/ui/gift';
import { leftWords, useLeft } from '@/ui/offer';
import { MiniHome, Rooms, useHeart } from '@/ui/home-card';
import { Badge, Button, Empty, Face, Failed, Half, IconButton, Loading, Row } from '@/ui/parts';
import { Text } from '@/ui/text';

const Part = ({ title, children }: { title: string; children: ReactNode }) => <View style={{ borderTopWidth: 1, borderColor: color.line, paddingVertical: 22, gap: 12 }}><Text kind="heading">{title}</Text>{children}</View>;
const Fact = ({ name, value }: { name: string; value: string }) => <View style={{ backgroundColor: color.canvas, borderRadius: radius.control, paddingHorizontal: 14, paddingVertical: 9 }}><Text kind="small" tone="inkSoft">{name}</Text><Text weight={600}>{value}</Text></View>;

export default function HomeScreen() {
    const id = Number(useLocalSearchParams<{ id: string }>().id);
    const found = useQuery({ queryKey: ['home', id], queryFn: () => call<Home | Gone>(`/homes/${id}`) });
    const router = useRouter();
    if (found.isPending) return <Loading />;
    if (found.isError) return <View style={{ paddingTop: 110 }}><Failed words={found.error.message} again={() => void found.refetch()} /></View>;
    if (found.data.gone && found.data.early) return <View style={{ paddingTop: 90, paddingHorizontal: 16 }}><Empty icon={Lock} title={`A home in ${found.data.name} opens soon`} text={`Everyone sees it from ${day(found.data.early, 'Australia/Melbourne')}. Members see it now.`} action={{ label: 'Search homes', onPress: () => router.dismissTo('/') }} /></View>;
    if (found.data.gone) return <ScrollView contentContainerStyle={{ paddingTop: 90, paddingHorizontal: 16, paddingBottom: 40, gap: 12 }}><Empty icon={House} title="This home is no longer here" text="It was sold, let or taken off. These are new." action={{ label: 'Search homes', onPress: () => router.dismissTo('/') }} />{found.data.homes.map((one) => <MiniHome key={one.id} home={one} photo={one.photos[0] ?? null} />)}</ScrollView>;
    return <Found page={found.data} />;
}

function OfferBand({ offers }: { offers: NonNullable<Home['offers']> }) {
    const router = useRouter();
    const left = useLeft(offers.endsAt, offers.now);
    return <View style={{ gap: 10, backgroundColor: color.actionSoft, borderWidth: 1, borderColor: color.action, borderRadius: radius.card, padding: 16, marginBottom: 20 }}><View><Text kind="strong" weight={700}>{offers.takes ? `Offers close in ${leftWords(left)}` : 'Offers are closed'}</Text>{offers.count !== null && <Text>{offers.count === 0 ? 'No offers yet' : offers.count === 1 ? '1 offer' : `${offers.count} offers`}{offers.best !== null ? `, highest ${whole(offers.best)}` : ''}</Text>}</View><Button label={offers.isMine ? 'See my offer' : 'Make an offer'} onPress={() => router.push(`/offer/${offers.round}`)} /></View>;
}

function Found({ page }: { page: Home }) {
    const { home } = page;
    const router = useRouter();
    const space = useSafeAreaInsets();
    const { start, signedIn } = useSession();
    const heart = useHeart(home.id);
    const saved = page.saved.includes(home.id);
    const [all, setAll] = useState(false);
    const [past, setPast] = useState(false);
    const mayAsk = (start?.on.ask ?? false) && (page.agent !== null || page.agency !== null || page.byOwner) && !page.ended;
    const mayBook = !page.ended && (page.visits.private || (page.visits.open && (page.times.length > 0 || (page.visits.planned ?? 0) > 0)));
    const long = (page.description?.length ?? 0) > 500;
    // A member shares their own link, so SRE knows who brought the visitor.
    const share = async () => {
        if (signedIn && start?.on.earn) { router.push(`/post/${home.id}`); return; }
        const mine = signedIn ? await call<Made>('/shares', { method: 'POST', body: { path: page.link.replace(/^https?:\/\/[^/]*/i, ''), title: home.address } }).catch(() => null) : null;
        const link = mine?.link ?? page.link;
        const words = [mine?.ad, home.address].filter(Boolean).join('\n');
        await Share.share(Platform.OS === 'ios' ? { url: link, message: words } : { message: `${words}\n${link}` });
    };
    const directions = () => { if (page.place) void Linking.openURL(Platform.OS === 'ios' ? `https://maps.apple.com/?daddr=${page.place.lat},${page.place.lng}` : `https://www.google.com/maps/dir/?api=1&destination=${page.place.lat},${page.place.lng}`); };
    /* Over the photo each button stands on its own white circle. Under it, the bar turns white and gives the price. */
    const round = past ? {} : { backgroundColor: 'rgba(255,255,255,0.94)' };
    const side = Platform.OS === 'web' ? 12 : 0;
    return (
        <View style={{ flex: 1, backgroundColor: color.surface }}>
            <Stack.Screen options={{ title: past ? home.price : '', headerStyle: { backgroundColor: past ? color.surface : 'transparent' }, headerBackVisible: false, headerLeft: () => <IconButton icon={ArrowLeft} says="Back" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={[round, { marginLeft: side }]} />, headerRight: () => <View style={{ flexDirection: 'row', gap: past ? 0 : 8, marginRight: side }}>{start?.on.assistant && <IconButton icon={Sparkles} says="Ask about this home" onPress={() => router.push(`/assistant?home=${home.id}`)} style={round} />}{!page.early && <IconButton icon={Share2} says="Share" onPress={() => void share()} style={round} />}<IconButton icon={Heart} says={saved ? 'Take out of saved' : 'Save this home'} onPress={() => heart(!saved)} ink={saved ? color.search : color.ink} fill={saved ? color.search : 'none'} style={round} /></View> }} />
            <ScrollView scrollEventThrottle={100} onScroll={(event) => setPast(event.nativeEvent.contentOffset.y > 220)} contentContainerStyle={{ paddingBottom: 120 + space.bottom }}>
                <Gallery photos={page.photos} name={home.address} />
                <View style={{ paddingHorizontal: 18, maxWidth: 760, width: '100%', alignSelf: 'center' }}>
                    <View style={{ paddingVertical: 20, gap: 8 }}>
                        {home.status !== 'active' && <Badge tone="info">{home.statusLabel}</Badge>}
                        <Text kind="title">{home.price}</Text><Text kind="strong" weight={500}>{home.address}</Text>
                        <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: 20, rowGap: 8, marginTop: 6 }}>{home.kind && <Text weight={600}>{home.kind}</Text>}<Rooms home={home} big />{home.land ? <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><SquareDashed size={21} color={color.inkSoft} /><Text weight={500}>{landSize(home.land)}</Text></View> : null}</View>
                        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 9, marginTop: 6 }}>{page.bond ? <Fact name="Bond" value={`$${formatNumber(page.bond)}`} /> : null}{page.available && <Fact name="Available from" value={plainDay(page.available)} />}{page.auction && <Fact name="Auction" value={`${day(page.auction, page.zone)}, ${hour(page.auction, page.zone)}`} />}{page.soldOn && page.ended && <Fact name={page.market === 'let' ? 'Let on' : 'Sold on'} value={plainDay(page.soldOn)} />}{home.bonus ? <Fact name="Bonus (SNB)" value={`$${formatNumber(home.bonus)}`} /> : null}</View>
                    </View>
                    {page.offers && (page.offers.takes || page.offers.isMine) && <OfferBand offers={page.offers} />}
                    {page.early && <View style={{ flexDirection: 'row', gap: 12, backgroundColor: color.actionSoft, borderRadius: radius.card, padding: 14, marginBottom: 20 }}><Lock size={21} color={color.actionDark} /><Text tone="actionDark" style={{ flex: 1 }}>Early Access. Everyone sees this home from {day(page.early, page.zone)}. Please keep it to yourself until then.</Text></View>}
                    {page.gift && <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(`${site}/groups/${page.gift?.slug}`)} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 56, borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.card, padding: 14, marginBottom: 20 }}><HeartHandshake size={25} color={color.good} /><Text style={{ flex: 1 }}>{page.gift.status === 'given' ? `This home gave ${whole(page.gift.cents)} to ${page.gift.name}.` : page.gift.status === 'pending' ? `Sold. ${whole(page.gift.cents)} is on its way to ${page.gift.name}.` : helps(page.gift.name, page.gift.raised)}</Text></Pressable>}
                    {(page.times.length > 0 || page.visits.private) && !page.ended && <Part title="Inspection">{page.times.map((one) => <View key={one.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.control, paddingLeft: 14, paddingRight: 6, paddingVertical: 6 }}><View style={{ flex: 1 }}><Text weight={600}>{day(one.start, page.zone)}</Text><Text>{hour(one.start, page.zone)} to {hour(one.end, page.zone)}</Text></View><IconButton icon={CalendarPlus} says={`Put ${day(one.start, page.zone)} in my calendar`} ink={color.actionDark} onPress={() => void addToCalendar({ title: `Open home, ${home.address}`, place: home.address, start: one.start, end: one.end, link: page.link })} />{page.visits.open && <Button label="Book" says={`Book ${day(one.start, page.zone)}, ${hour(one.start, page.zone)}`} onPress={() => router.push(`/book/${home.id}?time=${one.id}`)} style={{ width: 92 }} />}</View>)}{page.visits.private && <Button look="line" label="Ask for another time" onPress={() => router.push(`/book/${home.id}`)} />}</Part>}
                    {page.features.length > 0 && <Part title="Features"><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{page.features.map((one) => <View key={one} style={{ borderWidth: 1, borderColor: color.lineStrong, borderRadius: radius.control, paddingHorizontal: 13, paddingVertical: 8 }}><Text>{one}</Text></View>)}</View></Part>}
                    {page.description && <Part title={home.headline ?? 'About this home'}><Text numberOfLines={long && !all ? 9 : undefined}>{page.description}</Text>{long && <Button look="line" label={all ? 'Show less' : 'Read all'} onPress={() => setAll(!all)} />}</Part>}
                    {(page.video || page.tour) && <Part title="Video and tour"><Row>{page.video && <Half><Button look="line" icon={CirclePlay} label="Play the video" onPress={() => void WebBrowser.openBrowserAsync(page.video ?? '')} /></Half>}{page.tour && <Half><Button look="line" icon={CirclePlay} label="Walk through" onPress={() => void WebBrowser.openBrowserAsync(page.tour ?? '')} /></Half>}</Row></Part>}
                    {page.plans.length > 0 && <Part title="Floor plan">{page.plans.map((one) => <Image key={one.small} source={{ uri: one.large }} style={{ width: '100%', aspectRatio: 1.2 }} contentFit="contain" accessibilityLabel="Floor plan" />)}</Part>}
                    {page.place && <Part title="Where it is"><View style={{ flexDirection: 'row', gap: 10 }}><MapPin size={21} color={color.inkSoft} /><Text style={{ flex: 1 }}>{home.address}</Text></View><Button look="line" icon={Navigation} label="Directions" onPress={directions} /></Part>}
                    {page.schools.zoned.length + page.schools.near.length > 0 && <Part title="Schools">{[...page.schools.zoned.map((one) => ({ ...one, note: `In its zone, ${one.about.toLowerCase()}` })), ...page.schools.near.map((one) => ({ ...one, note: `${one.about.replace(/^./, (letter) => letter.toUpperCase())}, ${one.km} km` }))].map((one) => <View key={one.name + one.note} style={{ flexDirection: 'row', gap: 12 }}><GraduationCap size={21} color={color.inkSoft} /><View style={{ flex: 1 }}><Text weight={600}>{one.name}</Text><Text kind="small" tone="inkSoft">{one.note}</Text></View></View>)}</Part>}
                    <Part title={page.byOwner ? 'Owner' : 'Agent'}><View style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}><Face name={page.agent?.name ?? home.agent ?? home.agency} photo={page.agent?.photo ?? null} /><View style={{ flex: 1 }}><Text kind="strong">{page.agent?.name ?? home.agent ?? home.agency}</Text><Text tone="inkSoft">{home.agency}</Text></View></View></Part>
                    {page.similar.length > 0 && <Part title="Homes like this one">{page.similar.map((one) => <MiniHome key={one.id} home={one} photo={one.photos[0] ?? null} />)}</Part>}
                </View>
            </ScrollView>
            {(mayAsk || mayBook || page.phone) && <View style={{ position: 'absolute', left: 0, right: 0, bottom: 0, backgroundColor: color.surface, borderTopWidth: 1, borderColor: color.line, padding: 12, paddingBottom: 12 + space.bottom }}><Row>{mayAsk && <Half><Button look={mayBook ? 'line' : 'action'} label="Ask the agent" onPress={() => router.push(`/ask/${home.id}?rent=${page.market === 'rent' ? 1 : 0}`)} /></Half>}{mayBook && <Half><Button label="Book a visit" onPress={() => router.push(`/book/${home.id}`)} /></Half>}{page.phone && <Button look="line" icon={Phone} label="" says={`Call ${page.phone}`} onPress={() => void Linking.openURL(`tel:${(page.phone ?? '').replace(/[^\d+]/g, '')}`)} style={{ width: 54, paddingHorizontal: 0 }} />}</Row></View>}
        </View>
    );
}

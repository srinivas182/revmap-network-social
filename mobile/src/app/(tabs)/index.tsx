import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { BellPlus, List as ListIcon, Map as MapIcon, Search as SearchIcon, SlidersHorizontal, Sparkles } from 'lucide-react-native';
import { useDeferredValue, useMemo, useState } from 'react';
import { FlatList, Pressable, RefreshControl, ScrollView, TextInput, useWindowDimensions, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { color, radius } from '@/brand';
import { call, Problem, toQuery } from '@/lib/api';
import { list, toFilters } from '@/lib/filters';
import { dollars, formatNumber, landSize } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { Filters, Homes } from '@/lib/types';
import { FilterSheet } from '@/ui/filter-sheet';
import { HomeCard } from '@/ui/home-card';
import { HomeMap } from '@/ui/home-map';
import { Button, Chip, Empty, Failed, IconButton, Loading, Notice, Sheet } from '@/ui/parts';
import { SaveSearch } from '@/ui/save-search';
import { face, Text } from '@/ui/text';

type Place = { slug: string; label: string };
export default function SearchScreen() {
    const given = useLocalSearchParams();
    const key = JSON.stringify(given);
    // A new link or saved search starts afresh. What a person changes after that stays.
    return <SearchFor key={key} first={toFilters(given)} />;
}

function SearchFor({ first }: { first: Filters }) {
    const { width } = useWindowDimensions();
    const router = useRouter();
    const { start, signedIn } = useSession();
    const [filters, setFilters] = useState<Filters>(first);
    const [typed, setTyped] = useState('');
    const [typing, setTyping] = useState(false);
    const [left, setLeft] = useState<string[]>([]);
    const [open, setOpen] = useState<'filters' | 'save' | null>(null);
    const [onMap, setOnMap] = useState(false);
    const words = useDeferredValue(typed.trim());
    const places = useQuery({ queryKey: ['places', words], queryFn: () => call<Place[]>(`/places?q=${encodeURIComponent(words)}`), enabled: typing && words.length >= 2, staleTime: 3_600_000 });
    const query = toQuery(filters);
    const homes = useInfiniteQuery({ queryKey: ['homes', query], queryFn: ({ pageParam }) => call<Homes>(`/homes?${query}&page=${pageParam}`), initialPageParam: 1, getNextPageParam: (last) => (last.page * last.perPage < last.total && last.page < 100 ? last.page + 1 : undefined) });
    const change = (next: Partial<Filters>) => setFilters((now) => toFilters({ ...now, ...next }));
    const read = useMutation({ mutationFn: (say: string) => call<{ filters: Filters; left: string[] }>('/homes/words', { method: 'POST', body: { words: say } }), onSuccess: (answer) => { setFilters(toFilters(answer.filters)); setLeft(answer.left); setTyped(''); } });
    const ask = () => { setTyping(false); if (typed.trim() !== '' && start?.on.words) read.mutate(typed.trim()); };
    const pick = (one: Place) => { setTyping(false); setTyped(''); setLeft([]); change({ places: [...new Set([...(filters.places ?? []), one.slug])], area: undefined }); };
    const page = homes.data?.pages[0];
    const all = useMemo(() => homes.data?.pages.flatMap((one) => one.homes) ?? [], [homes.data]);
    const saved = useMemo(() => new Set(homes.data?.pages.flatMap((one) => one.saved) ?? []), [homes.data]);
    const columns = Math.max(1, Math.floor((width - 16) / 360));
    const without = (name: 'places' | 'kinds' | 'types' | 'not' | 'features' | 'words', value: string) => change({ [name]: list(filters[name]).filter((one) => one !== value) });
    const label = (slug: string) => page?.places.find((one) => one.slug === slug)?.label ?? slug.replace(/-/g, ' ');
    const money = filters.min && filters.max ? `${dollars(filters.min)} to ${dollars(filters.max)}` : filters.max ? `Up to ${dollars(filters.max)}` : filters.min ? `From ${dollars(filters.min)}` : null;
    const chips: [string, () => void][] = [
        ...(filters.places ?? []).map((one): [string, () => void] => [label(one), () => without('places', one)]), ...list(filters.kinds).map((one): [string, () => void] => [one.replace(/^./, (letter) => letter.toUpperCase()), () => without('kinds', one)]), ...(filters.types ?? []).map((one): [string, () => void] => [one, () => without('types', one)]), ...list(filters.not).map((one): [string, () => void] => [`No ${one}`, () => without('not', one)]),
        ...(money ? [[money, () => change({ min: undefined, max: undefined, unpriced: undefined })] as [string, () => void]] : []), ...(['beds', 'baths', 'cars'] as const).flatMap((one): [string, () => void][] => (filters[one] ? [[`${filters[one]}+ ${one}`, () => change({ [one]: undefined })]] : [])), ...(filters.land ? [[`${landSize(filters.land)} or more`, () => change({ land: undefined })] as [string, () => void]] : []),
        ...(filters.features ?? []).map((one): [string, () => void] => [one, () => without('features', one)]), ...(filters.words ?? []).map((one): [string, () => void] => [`Mentions “${one}”`, () => without('words', one)]), ...(filters.visits ? [['Open in 7 days', () => change({ visits: undefined })] as [string, () => void]] : []), ...(filters.area ? [['This part of the map', () => change({ area: undefined })] as [string, () => void]] : []),
    ];
    const count = page ? (page.total > page.countTo ? `${formatNumber(page.countTo)}+` : formatNumber(page.total)) : '';
    const top = (
        <View style={{ gap: 12, paddingBottom: 12 }}>
            {read.isError && <Notice tone="warn">{read.error.message}</Notice>}
            {left.length > 0 && <Notice tone="warn">{`I could not use: ${left.join(', ')}.`}</Notice>}
            {page?.featured && <HomeCard home={page.featured} saved={saved.has(page.featured.id)} />}
            {page && <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 10 }}><View style={{ flex: 1 }}><Text kind="heading" numberOfLines={2}>{page.name}</Text><Text tone="inkSoft">{page.total === 0 ? 'No homes yet' : `${count} ${page.total === 1 ? 'home' : 'homes'}`}</Text></View>{start?.on.searchAlerts && <IconButton icon={BellPlus} says="Tell me about new homes" onPress={() => (signedIn ? setOpen('save') : router.push('/sign-in'))} style={{ backgroundColor: color.actionSoft }} ink={color.actionDark} />}</View>}
        </View>
    );
    return (
        <SafeAreaView edges={['top', 'left', 'right']} style={{ flex: 1, backgroundColor: color.canvas }}>
            <View style={{ paddingHorizontal: 16, paddingTop: 8, gap: 10, zIndex: 5 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: color.surface, borderRadius: radius.pill, borderWidth: 1, borderColor: color.lineStrong, paddingLeft: 18, paddingRight: 5 }}>
                    <TextInput accessibilityLabel="Suburb, postcode or what you want" value={typed} onChangeText={(next) => { setTyped(next); setTyping(true); }} onSubmitEditing={ask} returnKeyType="search" autoCorrect={false} maxFontSizeMultiplier={1.4} placeholder={start?.on.words ? '3 bed with a shed under $900k' : 'Suburb or postcode'} placeholderTextColor={color.inkSoft} style={[{ flex: 1, minHeight: 52, fontSize: 16, color: color.ink }, face(400)]} />
                    <Pressable accessibilityRole="button" accessibilityLabel="Search" onPress={ask} style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: color.search, alignItems: 'center', justifyContent: 'center' }}><SearchIcon size={20} color="#ffffff" /></Pressable>
                </View>
                {typing && (places.data?.length ?? 0) > 0 && <View style={{ position: 'absolute', top: 68, left: 16, right: 16, backgroundColor: color.surface, borderRadius: radius.card, borderWidth: 1, borderColor: color.line, elevation: 8, shadowColor: '#000', shadowOpacity: 0.15, shadowRadius: 12, shadowOffset: { width: 0, height: 6 }, zIndex: 9 }}>{places.data?.slice(0, 6).map((one) => <Pressable key={one.slug} accessibilityRole="button" onPress={() => pick(one)} style={({ pressed }) => [{ minHeight: 48, justifyContent: 'center', paddingHorizontal: 18 }, pressed && { backgroundColor: color.canvas }]}><Text>{one.label}</Text></Pressable>)}</View>}
                <ScrollView horizontal showsHorizontalScrollIndicator={false} keyboardShouldPersistTaps="handled" style={{ marginHorizontal: -16 }} contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }}>{([['buy', 'Buy'], ['rent', 'Rent'], ['sold', 'Sold']] as const).map(([market, name]) => <Chip key={market} label={name} on={filters.market === market} onPress={() => change({ market, min: undefined, max: undefined })} />)}{chips.map(([name, off]) => <Chip key={name} label={name} off onPress={off} />)}</ScrollView>
                <View style={{ flexDirection: 'row', gap: 10 }}><View style={{ flex: 1 }}><Button look="line" icon={SlidersHorizontal} label="Filters" onPress={() => setOpen('filters')} /></View>{start?.on.map ? <View style={{ flex: 1 }}><Button look="line" icon={onMap ? ListIcon : MapIcon} label={onMap ? 'List' : 'Map'} onPress={() => setOnMap(!onMap)} /></View> : start?.on.assistant ? <View style={{ flex: 1 }}><Button look="line" icon={Sparkles} label="Ask SRE" onPress={() => router.push('/assistant')} /></View> : null}</View>
            </View>
            {onMap && start?.map ? <HomeMap map={start.map} filters={filters} /> : homes.isPending || read.isPending ? <Loading /> : homes.isError ? <Failed words={homes.error instanceof Problem ? homes.error.message : 'Please try again.'} again={() => void homes.refetch()} /> : (
                <FlatList key={columns} data={all} numColumns={columns} keyExtractor={(one) => String(one.id)} renderItem={({ item }) => <View style={{ flex: 1, maxWidth: `${100 / columns}%`, padding: columns > 1 ? 8 : 0 }}><HomeCard home={item} saved={saved.has(item.id)} /></View>} contentContainerStyle={{ padding: 16, gap: 16, paddingBottom: 104 }} ListHeaderComponent={top}
                    initialNumToRender={4} maxToRenderPerBatch={4} windowSize={7} removeClippedSubviews keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" onEndReachedThreshold={1.2} onEndReached={() => { if (homes.hasNextPage && !homes.isFetchingNextPage) void homes.fetchNextPage(); }}
                    refreshControl={<RefreshControl refreshing={homes.isRefetching && !homes.isFetchingNextPage} onRefresh={() => void homes.refetch()} tintColor={color.action} />}
                    ListEmptyComponent={<Empty icon={SearchIcon} title="No home fits all of this today" text={chips.length > 0 ? 'Take one filter off, and see what changes.' : 'New homes come every day.'} />}
                    ListFooterComponent={homes.isFetchingNextPage ? <Loading /> : page && page.unpriced > 0 && !homes.hasNextPage ? <View style={{ gap: 10, paddingVertical: 8 }}><Text tone="inkSoft">{page.unpriced} more fit, but give no price. We keep them apart, so your price always holds.</Text><Button look="line" label="See them" onPress={() => change({ unpriced: true })} /></View> : undefined} />
            )}
            {page && <FilterSheet open={open === 'filters'} onClose={() => setOpen(null)} filters={filters} types={page.types} features={page.features} onDone={(next) => { setOpen(null); setFilters(toFilters(next)); }} />}
            {page && <Sheet title="Tell me about new homes" open={open === 'save'} onClose={() => setOpen(null)}><SaveSearch name={page.name} filters={filters} done={() => setOpen(null)} /></Sheet>}
        </SafeAreaView>
    );
}
